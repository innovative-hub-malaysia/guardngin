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
	public $slow  = 0;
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
			GuardNgin_Old_Pictures::$disk->late += $this->slow;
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

/** A disk with a speed and a limit, and a clock that knows how long it wrote. It writes no real bytes, only the size. */
class Fake_Disk {
	public $speed = 0;
	public $space = 0;
	public $late  = 0;
	public $kill  = 0;
	public $most  = 0;
	public $wrote = 0;
	/** Time. @return float */
	public function now() {
		return microtime( true ) + $this->late;
	}
	/** MB that all files in uploads use. @return float */
	public function used() {
		clearstatcache();
		$n = 0;
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $GLOBALS['uploads'], FilesystemIterator::SKIP_DOTS ) ) as $f ) {
			$n += $f->isFile() ? $f->getSize() : 0;
		}
		return $n / MB_IN_BYTES;
	}
	/** Write. @return bool */
	public function write( $f, $data ) {
		$at = fstat( $f )['size'] + strlen( $data );
		if ( $this->kill && $at > $this->kill * MB_IN_BYTES ) {
			throw new Error( 'killed' );
		}
		$this->late  += $this->speed ? strlen( $data ) / MB_IN_BYTES / $this->speed : 0;
		$this->wrote += strlen( $data ) / MB_IN_BYTES;
		return ( ! $this->space || $this->used() + strlen( $data ) / MB_IN_BYTES <= $this->space ) && @ftruncate( $f, $at );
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
			// So the tests do not write 100 MB each time.
			GuardNgin_Old_Pictures::$disk = new Fake_Disk();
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
				unset( $GLOBALS['zone'], $GLOBALS['stub_timer'] );
				GuardNgin_Old_Pictures::$disk = null;
			}
		}
	);
}

/** A picture with a large copy. */
function noise( $name ) {
	$w = 2400;
	$h = 1800;
	static $made = '';
	$file = $GLOBALS['uploads'] . '/' . $name;
	if ( $made ) {
		file_put_contents( $file, $made );
		return $file;
	}
	if ( function_exists( 'imagecreatetruecolor' ) ) {
		mt_srand( 5 );
		$i = imagecreatetruecolor( $w, $h );
		for ( $n = 0; $n < $w * $h; $n++ ) {
			imagesetpixel( $i, $n % $w, intdiv( $n, $w ), mt_rand( 0, 0xFFFFFF ) );
		}
		imagejpeg( $i, $file, 100 );
	} else {
		$i = new Imagick();
		$i->newImage( $w, $h, 'gray', 'jpeg' );
		$i->addNoiseImage( Imagick::NOISE_RANDOM );
		$i->setImageCompressionQuality( 100 );
		$i->writeImage( $file );
	}
	$made = file_get_contents( $file );
	return $file;
}

/** One part. @return bool */
function part( $seconds = 45 ) {
	GuardNgin_Old_Pictures::$disk->late = 0;
	return GuardNgin_Pictures::old( time() + $seconds );
}

/** Copies after one more part. @return int */
function copies_after() {
	part();
	return copies_made();
}

/** One part that may make copies: when the night begins with the large proof, also the part after it. @return bool */
function night( $seconds = 60 ) {
	$more = part( $seconds );
	$s    = GuardNgin_Old_Pictures::state();
	return $more && $s['limit'] && ! $s['bytes'] ? part( $seconds ) : $more;
}

/** Change the state of the job. */
function old_state( $new ) {
	update_option( GuardNgin_Old_Pictures::STATE, $new + GuardNgin_Old_Pictures::state() );
}

/**
 * A disk that takes only small files: a longer one is cut off, as on a full disk. Needs PHP 8.3 with posix and pcntl.
 *
 * @param int      $bytes Largest file.
 * @param callable $run   Tests.
 * @return bool Could it be done?
 */
function small_files( $bytes, $run ) {
	if ( ! function_exists( 'posix_setrlimit' ) || ! function_exists( 'pcntl_signal' ) ) {
		echo "SKIPPED tests of a full disk: this PHP has no posix_setrlimit or pcntl_signal\n";
		return false;
	}
	pcntl_signal( SIGXFSZ, SIG_IGN );
	posix_setrlimit( POSIX_RLIMIT_FSIZE, $bytes, POSIX_RLIMIT_INFINITY );
	try {
		$run();
	} finally {
		posix_setrlimit( POSIX_RLIMIT_FSIZE, POSIX_RLIMIT_INFINITY, POSIX_RLIMIT_INFINITY );
	}
	return true;
}

/** Another night, some days later. */
function later( $days ) {
	$s = GuardNgin_Old_Pictures::state();
	foreach ( array( 'night', 'last', 'counted', 'wait', 'seen' ) as $k ) {
		$s[ $k ] = empty( $s[ $k ] ) ? 0 : $s[ $k ] - $days * DAY_IN_SECONDS;
	}
	old_state( $s );
}

/** A time zone in which it is this hour now. */
function at_hour( $h ) {
	$GLOBALS['zone'] = sprintf( '%+03d:00', ( $h - (int) gmdate( 'G' ) + 36 ) % 24 - 12 );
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
same( 'old: a number that is too small for the proof counts on every disk', array( true, false ), array( $O::short( 11 * MB_IN_BYTES, 40 * MB_IN_BYTES ), $O::short( 101 * MB_IN_BYTES, 200 * MB_IN_BYTES ) ) );
same( 'old: much slower than usual', array( true, false, false, false ), array( $O::is_slow( 7, 7, 2 ), $O::is_slow( 5, 5, 2 ), $O::is_slow( 1, 1, 0.1 ), $O::is_slow( 9, 9, 0 ) ) );

group( 'old held space', static function () use ( $O ) {
	is_dir( $GLOBALS['uploads'] ) || mkdir( $GLOBALS['uploads'], 0777, true );
	$up   = $GLOBALS['uploads'];
	$file = $up . $O::TMP;
	file_put_contents( $file, 'x' );
	GuardNgin_Rules::set_sending( 'no' );
	GuardNgin_Pictures::old( time() + 45 );
	same( 'old: given back when there is no work', false, is_file( $file ) );
	file_put_contents( $file, 'x' );
	$GLOBALS['zone'] = sprintf( '%+03d:00', ( 13 - (int) gmdate( 'G' ) + 36 ) % 24 - 12 );
	GuardNgin_Pictures::night();
	unset( $GLOBALS['zone'] );
	same( 'old: given back in the morning', false, is_file( $file ) );
	file_put_contents( $file, 'x' );
	GuardNgin_Schedule::deactivate();
	same( 'old: given back when GuardNgin is switched off', false, is_file( $file ) );
	mkdir( $file );
	same( 'old: it cannot be written', false, $O::prove() );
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
	same( 'totals: and the line says so', array( 'info', '1 of 3 pictures in the media library have a WebP copy' ), array_values( array_intersect_key( GuardNgin_Check_Pictures::judge_progress( $P::saved(), array( 'stop' => '' ) )[0], array( 'status' => 1, 'title' => 1 ) ) ) );
	$GLOBALS['wpdb']->twice = 1;
	same( 'totals: a file name that is stored twice', array( 2, 3, 2, 110, 50, 50, 1 ), $n() );
	$GLOBALS['wpdb']->last_error = 'gone away';
	same( 'totals: no answer of the database is not "all done"', array( null, null, null ), array_slice( $n(), 0, 3 ) );
	$GLOBALS['wpdb'] = $db;
} );

same( 'old: dashboard', array( array( 'pictures-webp', 'info', '1 of 4 pictures in the media library have a WebP copy' ), array( 'pictures-space', 'ask', 'The space of this website is nearly full, so copies of pictures wait' ), array( 'pictures-saved', 'ok', 'Pictures are 60% smaller for visitors' ) ), array_map( static function ( $i ) {
	return array( $i['id'], $i['status'], $i['title'] );
}, GuardNgin_Check_Pictures::judge_progress( array( 'left' => 0, 'done' => 2, 'all' => 4, 'copies' => 1, 'before' => 1000, 'after' => 400, 'disk' => 500 ), array( 'stop' => 'space' ) ) ) );
same( 'old: dashboard, all done, nothing smaller', array( 'ok' ), array_column( GuardNgin_Check_Pictures::judge_progress( array( 'left' => 0, 'done' => 2, 'all' => 2, 'copies' => 1, 'before' => 1000, 'after' => 1000, 'disk' => 500 ), array( 'stop' => 'space' ) ), 'status' ) );
same( 'old: dashboard, what one picture is', array( 1, 1 ), array( preg_match( '~^Each picture counts once, with all its sizes\. 2 wait\. ~', GuardNgin_Check_Pictures::judge_progress( array( 'left' => 0, 'done' => 2, 'all' => 4, 'copies' => 2, 'before' => 0, 'after' => 0, 'disk' => 0 ), array( 'stop' => '' ) )[0]['detail'] ), preg_match( '~^Each picture counts once, with all its sizes\.$~', GuardNgin_Check_Pictures::judge_progress( array( 'left' => 0, 'done' => 2, 'all' => 2, 'copies' => 2, 'before' => 0, 'after' => 0, 'disk' => 0 ), array( 'stop' => '' ) )[0]['detail'] ) ) );
same( 'old: dashboard, no answer', array( 'ask' ), array_column( GuardNgin_Check_Pictures::judge_progress( array( 'all' => null ), array() ), 'status' ) );
same( 'old: dashboard, pictures of nobody', array( array( 'pictures-webp', '3 of 3 pictures in the media library have a WebP copy' ), array( 'pictures-nobody', '7 pictures are left out: nobody knows who sent them' ) ), array_map( static function ( $i ) {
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
	old_state( array( 'last' => time(), 'night' => time(), 'limit' => 30 * MB_IN_BYTES, 'bytes' => 30 * MB_IN_BYTES ) );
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
	same( 'old: PHP may not write in uploads, nothing is made', array( false, 'folder', 0 ), array( night(), $O::state()['stop'], copies_made() ) );
	chmod( $up, 0777 );
	// Only this copy is refused, the disk is not full: its temporary name is taken by a folder.
	mkdir( "$up/2020/13.jpg.webp.gn-tmp" );
	old_state( array( 'last' => 0 ) );
	same( 'old: one bad place is not a full disk', array( true, '', 0, false ), array( night(), $O::state()['stop'], copies_made(), is_file( $up . $O::TMP ) ) );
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
	same( 'old: line while the copies are made', '0 of 3 pictures in the media library have a WebP copy', $line() );
	GuardNgin_Rules::set_sending( 'no' );
	same( 'old: line when nobody gets them', 'Pictures without a WebP copy: 6 of 6', $line() );
} );

oldpics( 'busy', static function () {
	$O = 'GuardNgin_Old_Pictures';
	$GLOBALS['server'] = static function () {
		return array( 'code' => 503, 'headers' => array(), 'body' => '' );
	};
	same( 'old: the website has trouble', array( false, 'down', 0 ), array( night(), $O::state()['stop'], copies_made() ) );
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
	same( 'time: too little, nothing is asked', array( true, array(), 0 ), array( part( 10 ), $asked, copies_made() ) );
	part( 16 );
	same( 'time: the question and one redirect end in time', true, 1 === count( $asked ) && $asked[0] <= 8 );
	part( 100 );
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
	at_hour( 13 );
	$P::night();
	same( 'timer: nothing by day', array( 0, false ), array( copies_made(), wp_next_scheduled( $P::NIGHT ) ) );
	at_hour( 3 );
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
	same( 'timer: after the large proof the copies come in a minute', array( 0, true ), array( copies_made(), abs( wp_next_scheduled( $P::NIGHT ) - time() - 60 ) < 3 ) );
	$P::night();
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

// No number of the server helps: the space must be proved, a little more than the next part needs.
oldpics( 'nearly full', static function () use ( $P ) {
	$O    = 'GuardNgin_Old_Pictures';
	$file = $GLOBALS['uploads'] . $O::TMP;
	$is   = small_files( 3 * MB_IN_BYTES, static function () use ( $O, $file ) {
		same( 'full: 3 MB are not enough to begin', array( false, 'space', 0, false ), array( night(), $O::state()['stop'], copies_made(), is_file( $file ) ) );
	} );
	$is || $O::full();
	$i = array_column( GuardNgin_Check_Pictures::judge_progress( $P::saved(), $O::state() ), null, 'id' )['pictures-space'];
	same( 'full: a person sees it, with the day of the next try', array( 'ask', true ), array( $i['status'], false !== strpos( $i['detail'], wp_date( 'Y-m-d', time() + WEEK_IN_SECONDS ) ) ) );
	for ( $n = 1; $n < 7; $n++ ) {
		later( 1 );
		$wait = $O::state()['wait'];
		same( "full: night $n does not even try", array( false, 'space', 0, $wait ), array( night(), $O::state()['stop'], copies_made(), $O::state()['wait'] ) );
	}
	later( 1.1 );
	same( 'full: after a week it goes on when there is space', array( false, '', 6, false ), array( night(), $O::state()['stop'], copies_made(), $O::state()['wait'] > time() ) );
} );

oldpics( 'proof', static function () use ( $P ) {
	$O    = 'GuardNgin_Old_Pictures';
	$file = $GLOBALS['uploads'] . $O::TMP;
	clearstatcache();
	$O::$disk->speed = 2;
	same( 'proof: small on a slow disk, and nothing stays', array( 8, false ), array( (int) ( $O::prove() / MB_IN_BYTES ), is_file( $file ) ) );
	$O::$disk->speed = 0.1;
	same( 'proof: a disk that writes nearly nothing', array( true, false ), array( $O::prove() <= 1.5 * MB_IN_BYTES, is_file( $file ) ) );
	$O::$disk->speed = 1;
	same( 'proof: as much as one large copy needs', 9 * MB_IN_BYTES, $O::prove( 9 * MB_IN_BYTES - 5 ) );
	$O::$disk = null;
	clearstatcache();
	same( 'proof: with real bytes', array( true, false ), array( $O::prove( $O::LEAST ) >= $O::LEAST, is_file( $file ) ) );
	$O::$disk = new Fake_Disk();
} );

// The first part of a night looks how much space there is, and makes no copies.
foreach ( array( '50 MB/s' => array( 50, 100, 50, '' ), '2 MB/s' => array( 2, 80, 30, '' ), '1 MB/s' => array( 1, 10, 0, 'disk' ), '1.55 MB/s' => array( 1.55, 62, 12, '' ), '1.49 MB/s' => array( 1.49, 15, 0, 'disk' ) ) as $name => $c ) {
	oldpics( "speed $name", static function () use ( $name, $c, $P ) {
		$O               = 'GuardNgin_Old_Pictures';
		$O::$disk->speed = $c[0];
		$more            = part( 45 );
		$s               = $O::state();
		same( "speed $name: written, allowed, reason, copies", array( $c[1], $c[2], $c[3], 0, false ), array( (int) round( $O::$disk->wrote ), (int) round( $s['limit'] / MB_IN_BYTES ), $s['stop'], copies_made(), is_file( $GLOBALS['uploads'] . $O::TMP ) ) );
		same( "speed $name: in time", true, $O::$disk->late <= 43 );
		same( "speed $name: then the copies", $c[2] ? array( true, 6 ) : array( false, 0 ), array( $more, copies_after() ) );
		later( 1 );
		$O::$disk->wrote = 0;
		$O::$disk->speed = 50;
		same( "speed $name: every night anew", true, ! part() || $O::$disk->wrote > 99 );
	} );
}

// Many nights on a small disk where the server gives no number. GUARDNGIN_LONG=1: with 150 MB of copies, some minutes.
$many = getenv( 'GUARDNGIN_LONG' ) ? 100 : 24;
foreach ( array( 30 => false, 80 => false, 105 => true, 200 => true ) as $free => $some ) {
	oldpics( "free $free", static function () use ( $free, $some, $many ) {
		$O = 'GuardNgin_Old_Pictures';
		$d = $O::$disk;
		// Copies that nobody can make small: each picture gets one of 2.7 MB.
		$file = noise( '2020/20.jpg' );
		for ( $id = 21; $id < $many; $id++ ) {
			link( $file, $GLOBALS['uploads'] . "/2020/$id.jpg" );
			attachment( $id, "2020/$id.jpg", array(), 900 * DAY_IN_SECONDS );
		}
		$was       = $d->used();
		$d->space  = $was + $free;
		$low       = $free;
		$most      = 0;
		for ( $n = 0; $n < 12; $n++ ) {
			$before = $d->used();
			for ( $k = 0; $k < 60 && part(); $k++ ) {
				$low = min( $low, $d->space - $d->used() );
			}
			$low  = min( $low, $d->space - $d->used() );
			$most = max( $most, $d->used() - $before );
			later( 1 );
		}
		if ( $many > 24 ) {
			printf( "free %d MB: %d copies, at most %.1f MB in one night, never less than %.1f MB free\n", $free, copies_made(), $most, $low );
		}
		same( "free $free: at least 50 MB stay, or all of it", true, $low >= min( 50, $free ) );
		same( "free $free: copies", $some, copies_made() > 0 );
		same( "free $free: never more than 50 MB in one night", true, $most <= 50 );
		same( "free $free: it ends", $many > 24 || ! $some ? 'space' : '', $O::state()['stop'] );
	} );
}

oldpics( 'killed', static function () use ( $P ) {
	$O    = 'GuardNgin_Old_Pictures';
	$file = $GLOBALS['uploads'] . $O::TMP;
	$die  = static function () use ( $file, $O ) {
		try {
			part();
		} catch ( Error $e ) {
			clearstatcache();
			return array( $e->getMessage(), is_file( $file ), $O::state()['limit'] );
		}
		return 'not killed';
	};
	$O::$disk->kill = 60;
	same( 'killed: in the middle of the large proof', array( 'killed', true, 0 ), $die() );
	$O::$disk->kill = 0;
	same( 'killed: the next run removes the file and begins again', array( true, 100.0, false ), array( part(), $O::$disk->wrote - 60, is_file( $file ) ) );
	later( 1 );
	$O::$disk->kill = 60;
	$die();
	$die();
	$O::$disk->wrote = 0;
	same( 'killed: a server that always does it is not asked all night', array( false, 'killed', 0, false ), array( part(), $O::state()['stop'], $O::$disk->wrote, is_file( $file ) ) );
	$O::$disk->kill = 0;
	later( 1 );
	same( 'killed: the next night tries again', array( false, 6 ), array( night(), copies_made() ) );
} );

oldpics( 'in time', static function () use ( $P ) {
	$O                 = 'GuardNgin_Old_Pictures';
	$home              = $GLOBALS['server'];
	$GLOBALS['server'] = static function () use ( $home, $O ) {
		$O::$disk->late += 19;
		return $home();
	};
	$O::$disk->speed = 2;
	part();
	same( 'in time: large proof after a slow home page', array( true, 'disk' ), array( $O::$disk->late <= 45, $O::state()['stop'] ) );
	old_state( array( 'stop' => '', 'limit' => 30 * MB_IN_BYTES, 'counted' => 0 ) );
	update_post_meta( 11, $P::SAVED, '1|1|1|1' );
	$GLOBALS['wpdb']->slow = 8;
	part();
	same( 'in time: the weekly count stops', array( true, 0 ), array( $O::$disk->late <= 45 - $P::SECONDS / 2, copies_made() ) );
	$GLOBALS['wpdb']->slow = 3;
	$began = microtime( true );
	part();
	same( 'in time: home page, count, small proof and pictures', array( true, 6 ), array( $O::$disk->late + microtime( true ) - $began <= 45, copies_made() ) );
} );

// Opened every five hours: the space of the first visit is used at the second.
oldpics( 'few visits', static function () {
	part();
	later( 5 / 24 );
	part();
	same( 'few visits: copies come', 6, copies_made() );
	picture( '2020/14.jpg', 900, 700 );
	attachment( 14, '2020/14.jpg', array(), 900 * DAY_IN_SECONDS );
	later( 5 / 24 );
	GuardNgin_Old_Pictures::$disk->wrote = 0;
	part();
	same( 'few visits: then it looks again', array( 6, true ), array( copies_made(), GuardNgin_Old_Pictures::$disk->wrote > 99 ) );
} );

oldpics( 'large copy', static function () use ( $P ) {
	$O    = 'GuardNgin_Old_Pictures';
	$file = noise( '2020/20.jpg' );
	attachment( 20, '2020/20.jpg', array(), 900 * DAY_IN_SECONDS );
	$O::$disk->speed = 1;
	old_state( array( 'night' => time(), 'last' => time(), 'limit' => 12 * MB_IN_BYTES ) );
	same( 'large: more than this part has proved, so it waits', array( true, 0, 0 ), array( part(), copies_made(), get_post_meta( 20, $P::OLD )['tries'] ) );
	for ( $n = 0; $n < 9 && night(); $n++ ) {
		continue;
	}
	same( 'large: the next part proves enough for it', array( true, 7, '' ), array( is_file( "$file.webp" ) && filesize( "$file.webp" ) > $O::LEAST / 2, copies_made(), get_post_meta( 20, $P::LEFT ) ) );
	// It is not left out because the night is nearly over.
	unlink( "$file.webp" );
	delete_post_meta( 20, $P::SAVED );
	old_state( array( 'limit' => 12 * MB_IN_BYTES, 'bytes' => 11 * MB_IN_BYTES ) );
	for ( $n = 0; $n < 9 && night(); $n++ ) {
		continue;
	}
	same( 'large: no room any more in this night, so the next one', array( 'limit', '', '' ), array( $O::state()['stop'], get_post_meta( 20, $P::LEFT ), get_post_meta( 20, $P::SAVED ) ) );
	later( 1 );
	$O::$disk->speed = 0;
	night();
	same( 'large: made in the next night', true, is_file( "$file.webp" ) );
	// The disk is too slow to prove that much within the time.
	unlink( "$file.webp" );
	delete_post_meta( 20, $P::SAVED );
	$P::$did = array( 'bytes' => 0, 'room' => $O::LEAST / 2, 'asked' => $O::MOST ) + $P::$did;
	same( 'large: not for ever', array( true, array( '20.jpg: its copy is too large for this slow server' ) ), array( $P::work( 20, microtime( true ), $P::OLD ), get_post_meta( 20, $P::LEFT ) ) );
	$P::$did['room'] = null;
} );

// A full disk is not the fault of the picture.
oldpics( 'full costs no try', static function () use ( $P ) {
	$O  = 'GuardNgin_Old_Pictures';
	$is = small_files( 2000, static function () use ( $O, $P ) {
		// The space was proved, and then something else filled the disk.
		for ( $n = 0; $n < 8; $n++ ) {
			$P::$did['full'] = false;
			same( "no try: night $n", array( false, true, 0 ), array( $P::work( 13, microtime( true ), $P::OLD ), $P::$did['full'], copies_made() ) );
		}
		same( 'no try: nothing is marked as failed', array( '', 0 ), array( get_post_meta( 13, $P::FAILED ), get_post_meta( 13, $P::OLD )['tries'] ) );
		// The same with a new upload.
		update_post_meta( 12, $P::QUEUE, array( 'n' => 0, 'tries' => 0 ) );
		for ( $n = 0; $n < 8; $n++ ) {
			$GLOBALS['cron'] = array();
			$P::run();
		}
		same( 'no try: a new upload waits, and is tried every hour', array( '', 0, true ), array( get_post_meta( 12, $P::FAILED ), get_post_meta( 12, $P::QUEUE )['tries'], wp_next_scheduled( $P::HOOK ) > time() + 3000 ) );
		same( 'no try: and the old ones wait a week', array( 'space', true ), array( $O::state()['stop'], $O::state()['wait'] > time() + 6 * DAY_IN_SECONDS ) );
	} );
	if ( $is ) {
		// PHP was killed in the middle of a test.
		file_put_contents( $GLOBALS['uploads'] . $O::TMP, 'x' );
		$P::run();
		clearstatcache();
		same( 'no try: the next run removes an old test file', false, is_file( $GLOBALS['uploads'] . $O::TMP ) );
		later( 8 );
		night();
		same( 'no try: all copies when there is space again', array( 6, 3 ), array( copies_made(), $P::saved()['done'] ) );
	}
	$left = array_filter( array_merge( scandir( $GLOBALS['uploads'] . '/2020' ), scandir( $GLOBALS['uploads'] ) ), static function ( $f ) {
		return ! preg_match( '~^\.|\.(jpg|webp)$|^2020$~', $f );
	} );
	same( 'no try: no other files stay', array(), array_values( $left ) );
} );

oldpics( 'marked before', static function () use ( $P ) {
	$up = $GLOBALS['uploads'];
	night();
	// So 1.2.0 and earlier marked a picture on a full disk.
	unlink( "$up/2020/12.jpg.webp" );
	update_post_meta( 12, $P::FAILED, array( '12.jpg: PHP stopped, or the file could not be written', '12-300x200.jpg: cannot be read' ) );
	$made = get_post_meta( 12, $P::COPIES );
	unset( $made['12.jpg'] );
	update_post_meta( 12, $P::COPIES, $made );
	later( 8 );
	// The weekly count finds it, and then the night begins with the large proof.
	part();
	night();
	same( 'marked: another chance', array( 6, array( '12-300x200.jpg: cannot be read' ) ), array( copies_made(), get_post_meta( 12, $P::FAILED ) ) );
} );

oldpics( 'read only', static function () use ( $P ) {
	$O    = 'GuardNgin_Old_Pictures';
	$file = $GLOBALS['uploads'] . $O::TMP;
	if ( ! function_exists( 'pcntl_fork' ) ) {
		return;
	}
	file_put_contents( $file, 'x' );
	// In a process of its own: a constant stays for ever.
	$pid = pcntl_fork();
	if ( ! $pid ) {
		define( 'GUARDNGIN_READONLY', true );
		at_hour( 3 );
		$P::night();
		posix_kill( getmypid(), SIGKILL );
	}
	pcntl_waitpid( $pid, $status );
	clearstatcache();
	same( 'read only: the held space is given back at night', array( false, 0 ), array( is_file( $file ), copies_made() ) );
} );

// Nobody opens this website at night.
oldpics( 'by day', static function () use ( $P ) {
	$O = 'GuardNgin_Old_Pictures';
	at_hour( 13 );
	$GLOBALS['stub_timer'] = true;
	$go = static function () use ( $P ) {
		$GLOBALS['cron'] = array();
		$P::night();
		return array( copies_made(), (bool) wp_next_scheduled( $P::NIGHT ) );
	};
	same( 'day: not on the first day', array( 0, false ), $go() );
	later( 2 );
	same( 'day: not after two', array( 0, false ), $go() );
	later( 1.1 );
	$GLOBALS['stub_timer'] = false;
	same( 'day: never in the request of a visitor', array( 0, false ), $go() );
	$GLOBALS['stub_timer'] = true;
	$lock = GuardNgin_Lock::take();
	same( 'day: somebody else works, later', array( 0, true ), $go() );
	same( 'day: with a longer pause than at night', true, wp_next_scheduled( $P::NIGHT ) > time() + 250 );
	GuardNgin_Lock::give( $lock );
	same( 'day: after three nights without work it begins', array( 0, true ), $go() );
	same( 'day: after three nights without work the copies come', array( 6, false ), $go() );
	at_hour( 3 );
	night();
	picture( '2020/14.jpg', 900, 700 );
	attachment( 14, '2020/14.jpg', array(), 900 * DAY_IN_SECONDS );
	at_hour( 13 );
	same( 'day: a night with work ends it', array( 6, false ), $go() );
	later( 4 );
	same( 'day: and four days later it works by day again', array( array( 6, true ), array( 7, false ) ), array( $go(), $go() ) );
} );

// What a person reads must be true in every state.
group( 'old sentences', static function () {
	$n    = array( 'left' => 0, 'done' => 1, 'all' => 4, 'copies' => 1, 'before' => 0, 'after' => 0, 'disk' => 0 );
	$now  = time();
	$say  = static function ( $s ) use ( $n ) {
		return implode( ' | ', array_map( static function ( $i ) {
			return $i['title'] . '. ' . $i['detail'];
		}, GuardNgin_Check_Pictures::judge_progress( $n, $s + array( 'stop' => '' ) ) ) );
	};
	$day   = $now - 5 * DAY_IN_SECONDS;
	$cases = array(
		'new'          => array( array(), 'at night, a few at a time', 'by day|slow|space|full' ),
		'night'        => array( array( 'last' => $now, 'seen' => $now ), 'at night, a few at a time', 'by day|slow|space|full' ),
		'day'          => array( array( 'last' => $now, 'seen' => $day ), 'works by day', 'at night, a few|slow|space|full' ),
		'nobody'       => array( array( 'last' => $day, 'seen' => $day ), 'did not run since ' . wp_date( 'Y-m-d', $day ), 'at night, a few|by day|slow|space|full' ),
		'slow'         => array( array( 'last' => $now, 'seen' => $now, 'stop' => 'slow' ), 'slower than usual', 'space|full|answer' ),
		'home page'    => array( array( 'last' => $now, 'seen' => $now, 'stop' => 'site' ), 'slower than usual', 'space|full|answer' ),
		'down'         => array( array( 'last' => $now, 'seen' => $now, 'stop' => 'down' ), 'did not answer', 'slower|space|full' ),
		'disk'         => array( array( 'last' => $now, 'seen' => $now, 'stop' => 'disk' ), 'too slow to make sure that enough space stays free', 'usual|full' ),
		'killed'       => array( array( 'last' => $now, 'seen' => $now, 'stop' => 'killed' ), 'stopped PHP', 'usual|full|slow' ),
		'full'         => array( array( 'last' => $now, 'seen' => $now, 'stop' => 'space', 'wait' => $now + 3 * DAY_IN_SECONDS ), 'not before ' . wp_date( 'Y-m-d', $now + 3 * DAY_IN_SECONDS ), 'at night|by day|slow|every' ),
		'full, day'    => array( array( 'last' => $now, 'seen' => $day, 'stop' => 'site', 'wait' => $now + 3 * DAY_IN_SECONDS ), 'nearly full', 'at night|by day|slow|every' ),
		'little space' => array( array( 'last' => $now, 'seen' => $now, 'stop' => 'space' ), 'every time', 'at night|by day|slow|not before' ),
		'folder'       => array( array( 'last' => $now, 'seen' => $now, 'stop' => 'folder' ), 'may not write', 'at night|by day|slow|full' ),
	);
	foreach ( $cases as $name => $c ) {
		$text = $say( $c[0] );
		same( "sentences: $name", array( true, 0 ), array( false !== strpos( $text, $c[1] ), preg_match( '~' . $c[2] . '~', $text ) ) );
	}
} );
