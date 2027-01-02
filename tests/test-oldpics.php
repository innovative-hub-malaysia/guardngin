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
	public $asked = 0;
	/** Pictures of staff, and those without an author. @return array */
	private function pictures() {
		$out = array_filter( array_keys( $GLOBALS['posts'] ), static function ( $id ) {
			return ! (int) get_post_field( 'post_author', $id ) || user_can( (int) get_post_field( 'post_author', $id ), 'upload_files' );
		} );
		rsort( $out );
		return $out;
	}
	public function get_var( $q ) {
		if ( is_array( $q ) && strpos( $q[0], 's.meta_id IS NULL' ) ) {
			++$this->asked;
			$todo = array_filter( $this->pictures(), static function ( $id ) {
				return '' === get_post_meta( $id, '_guardngin_saved' );
			} );
			if ( strpos( $q[0], 'COUNT(' ) ) {
				return count( $todo );
			}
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
		if ( is_array( $q ) && strpos( $q[0], 'p.ID > %d' ) ) {
			$ids = array_filter( $this->pictures(), static function ( $id ) use ( $q ) {
				return $id > end( $q[1] ) && '' === get_post_meta( $id, '_guardngin_saved' );
			} );
			sort( $ids );
			return array_slice( $ids, 0, 200 );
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
}

/** A disk with a speed and a limit, and a clock that knows how long it wrote. It writes no real bytes, only the size. */
class Fake_Disk {
	public $speed = 0;
	public $space = 0;
	public $late  = 0;
	public $from  = 0;
	public $kill  = 0;
	public $gone  = 0;
	public $most  = 0;
	public $wrote = 0;
	/** Time. Only what the disk needs counts, not how busy this computer is. @return float */
	public function now() {
		$this->from = $this->from ? $this->from : time();
		return $this->from + $this->late;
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
		if ( $this->gone && $at > $this->gone * MB_IN_BYTES ) {
			// GuardNgin is switched off at this moment.
			$this->gone = 0;
			GuardNgin_Old_Pictures::release();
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
			at_hour( 3 );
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
				GuardNgin_Pictures::$made     = null;
			}
		}
	);
}

/** A picture with a large copy. The plugin makes its WebP once, for real, and then always gets this one: it is the same picture each time, and half a second of work. */
function noise( $name ) {
	$w = 2400;
	$h = 1800;
	static $made = '';
	static $webp = array();
	$file = $GLOBALS['uploads'] . '/' . $name;
	if ( $made ) {
		GuardNgin_Pictures::$made = $webp;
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
	$made   = file_get_contents( $file );
	$encode = new ReflectionMethod( 'GuardNgin_Pictures', 'encode' );
	PHP_VERSION_ID < 80100 && $encode->setAccessible( true );
	$webp                     = array( md5( $made ) => $encode->invoke( null, $file ) );
	GuardNgin_Pictures::$made = $webp;
	return $file;
}

/** One part. When this computer was busy meanwhile, real writing looks slow, and the night ends: then it goes on, as on a quiet computer. @return bool */
function part( $seconds = 45 ) {
	$O              = 'GuardNgin_Old_Pictures';
	$at             = array( microtime( true ), worked() );
	$O::$disk->late = 0;
	$O::$disk->from = time();
	$more           = GuardNgin_Pictures::old( $O::$disk->from + $seconds );
	if ( 'slow' === $O::state()['stop'] && microtime( true ) - $at[0] > 1 + 2 * ( worked() - $at[1] ) ) {
		old_state( array( 'stop' => '' ) );
		$more = (bool) $O::next();
	}
	return $more;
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
	foreach ( array( 'night', 'last', 'counted', 'wait', 'seen', 'again', 'end', 'from' ) as $k ) {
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
	same( 'totals: nothing done, one file with two entries is one, and one without an author counts', array( 0, 4, 1, 0, 0, 0, 0 ), $n() );
	update_post_meta( 1, $P::SAVED, '100|40|50|2' );
	$GLOBALS['posts'][1]['post_author'] = '77';
	same( 'totals: done, then its author may not upload any more', array( 1, 4, 1, 100, 40, 50, 1 ), $n() );
	update_post_meta( 2, $P::SAVED, '10|10|0|0' );
	update_post_meta( 6, $P::SAVED, '-' );
	same( 'totals: two still wait', array( 2, 4, 1, 110, 50, 50, 1 ), $n() );
	same( 'totals: and the line says so', array( 'info', '1 of 4 pictures in the media library have a WebP copy' ), array_values( array_intersect_key( GuardNgin_Check_Pictures::judge_progress( $P::saved(), array( 'stop' => '' ) )[0], array( 'status' => 1, 'title' => 1 ) ) ) );
	$GLOBALS['wpdb']->twice = 1;
	same( 'totals: a file name that is stored twice', array( 2, 4, 1, 110, 50, 50, 1 ), $n() );
	$GLOBALS['wpdb']->last_error = 'gone away';
	same( 'totals: no answer of the database is not "all done"', array( null, null, null ), array_slice( $n(), 0, 3 ) );
	$GLOBALS['wpdb'] = $db;
} );

same( 'old: dashboard', array( array( 'pictures-webp', 'info', '1 of 4 pictures in the media library have a WebP copy' ), array( 'pictures-space', 'ask', 'The space of this website is nearly full, so copies of pictures wait' ), array( 'pictures-saved', 'ok', 'Pictures are 60% smaller for visitors' ) ), array_map( static function ( $i ) {
	return array( $i['id'], $i['status'], $i['title'] );
}, GuardNgin_Check_Pictures::judge_progress( array( 'left' => 0, 'done' => 2, 'all' => 4, 'copies' => 1, 'before' => 1000, 'after' => 400, 'disk' => 500 ), array( 'stop' => 'space' ) ) ) );
same( 'old: dashboard, all done, nothing smaller', array( 'ok' ), array_column( GuardNgin_Check_Pictures::judge_progress( array( 'left' => 0, 'done' => 2, 'all' => 2, 'copies' => 1, 'before' => 1000, 'after' => 1000, 'disk' => 500 ), array( 'stop' => 'space' ) ), 'status' ) );
same( 'old: dashboard, what one picture is', array( 1, 1 ), array( preg_match( '~^Each image counts once, with all its sizes\. 2 of 4 images wait\. ~', GuardNgin_Check_Pictures::judge_progress( array( 'left' => 0, 'done' => 2, 'all' => 4, 'copies' => 2, 'before' => 0, 'after' => 0, 'disk' => 0 ), array( 'stop' => '' ) )[0]['detail'] ), preg_match( '~^Each image counts once, with all its sizes\.$~', GuardNgin_Check_Pictures::judge_progress( array( 'left' => 0, 'done' => 2, 'all' => 2, 'copies' => 2, 'before' => 0, 'after' => 0, 'disk' => 0 ), array( 'stop' => '' ) )[0]['detail'] ) ) );
same( 'old: dashboard, no answer', array( 'ask' ), array_column( GuardNgin_Check_Pictures::judge_progress( array( 'all' => null ), array() ), 'status' ) );
same( 'old: dashboard, pictures of nobody', array( array( 'pictures-webp', '3 of 3 pictures in the media library have a WebP copy' ), array( 'pictures-nobody', '7 pictures are left out: their author may not upload files' ) ), array_map( static function ( $i ) {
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
	$P::night();
	$P::night();
	same( 'old: new uploads come after them, and get their timer back', array( 6, false, true ), array( copies_made(), wp_next_scheduled( $P::NIGHT ), wp_next_scheduled( $P::HOOK ) && wp_next_scheduled( $P::HOOK ) <= time() + 2 ) );
	delete_post_meta( 11, $P::QUEUE );
	array_map( 'unlink', glob( $GLOBALS['uploads'] . '/2020/*.webp' ) );
	foreach ( array( 11, 12, 13 ) as $id ) {
		delete_post_meta( $id, $P::SAVED );
	}
	$GLOBALS['posts'][12]['post_author'] = 0;
	$GLOBALS['posts'][13]['post_author'] = 77;
	night();
	same( 'old: files of customers are left alone, and one without an author gets its copies', array( 4, 0, 2, 2, 1 ), array( copies_made(), count( glob( $GLOBALS['uploads'] . '/2020/13*.webp' ) ), $P::saved()['done'], $P::saved()['all'], $P::saved()['left'] ) );
} );

oldpics( 'space', static function () use ( $P ) {
	$O  = 'GuardNgin_Old_Pictures';
	$up = $GLOBALS['uploads'];
	foreach ( array( 'all that was written' => array( 'wrote' => $O::WRITE ) ) as $what => $much ) {
		old_state( array( 'last' => time(), 'night' => time(), 'stop' => '', 'total' => 0, 'wrote' => 0 ) );
		old_state( $much );
		same( "old: enough for one night, $what", array( false, 'limit', 0, 0 ), array( night(), $O::state()['stop'], copies_made(), $O::$disk->wrote ) );
		same( 'old: and it stays so until the next night', array( false, 0 ), array( night(), copies_made() ) );
	}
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
	// Sizes made again, and one of them had no copy any more: out until its copies are checked.
	unlink( $P::files( 11 )[0] . '.webp' );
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

oldpics( 'cut', static function () use ( $O ) {
	$GLOBALS['server'] = static function () {
		return new WP_Error( 'x', 'cURL error 28: Operation timed out' );
	};
	$bad = static function () {
		$c = get_option( GuardNgin_Schedule::CHAIN );
		return ! empty( $c['bad'] );
	};
	same( 'cut: this request had too little time, so later, and nothing bad is written down', array( true, '', true, false ), array( part( 16 ), $O::state()['stop'], $O::state()['again'] > time(), $bad() ) );
	old_state( array( 'again' => 0 ) );
	same( 'cut: no answer in the whole time is one', array( false, 'down', true ), array( part( 100 ), $O::state()['stop'], $bad() ) );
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
	same( 'timer: more to do, again at once', true, abs( wp_next_scheduled( $P::NIGHT ) - time() - $S::BREATH ) < 2 );
	GuardNgin_Lock::give( $lock );
	$home              = $GLOBALS['server'];
	$planned           = null;
	$GLOBALS['server'] = static function () use ( $home, $P, &$planned ) {
		$planned = wp_next_scheduled( $P::NIGHT );
		return $home();
	};
	$P::night();
	same( 'timer: planned before the work', true, (bool) $planned );
	same( 'timer: after the large proof the copies come at once', array( 0, true ), array( copies_made(), abs( wp_next_scheduled( $P::NIGHT ) - time() - $S::BREATH ) < 2 ) );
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
	// Now is another question than then: the hosting company can have given more space since.
	same( 'full: with space again it is not used up', array( false, false ), array( $O::used( $O::state() ), is_file( $file ) ) );
	$is ? small_files( 3 * MB_IN_BYTES, static function () use ( $O, $file ) {
		same( 'full: not even 10 MB', array( true, false ), array( $O::used( $O::state() ), is_file( $file ) ) );
		same( 'full: no file is written when the disk took all files', array( false, false ), array( $O::used( array( 'wait' => 0 ) ), is_file( $file ) ) );
	} ) : null;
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
	// lane 155. A second name of a file of the website.
	$own = $GLOBALS['uploads'] . '/own.txt';
	file_put_contents( $own, 'mine' );
	link( $own, $file );
	same( 'proof: never into a file that was there', array( true, 'mine', false ), array( $O::prove( $O::LEAST ) >= $O::LEAST, file_get_contents( $own ), is_file( $file ) ) );
	file_put_contents( $file, 'left by a killed PHP' );
	same( 'proof: what was left goes', array( true, false ), array( $O::prove( $O::LEAST ) >= $O::LEAST, is_file( $file ) ) );
	unlink( $own );
	$O::$disk = new Fake_Disk();
} );

// The first part of a night looks how much space there is, and makes no copies.
foreach ( array( '50 MB/s' => array( 50, 61, 11, '' ), '2 MB/s' => array( 2, 61, 11, '' ), '1 MB/s' => array( 1, 10, 0, 'disk' ), '1.55 MB/s' => array( 1.55, 61, 11, '' ), '1.49 MB/s' => array( 1.49, 15, 0, 'disk' ) ) as $name => $c ) {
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
		same( "speed $name: every night anew", true, ! part() || $O::$disk->wrote > 60 );
	} );
}

// Many nights on a small disk where the server gives no number. GUARDNGIN_LONG=1: with 150 MB of copies, some minutes.
$many = getenv( 'GUARDNGIN_LONG' ) ? 100 : 24;
foreach ( array( 30 => false, 60 => false, 80 => true, 105 => true, 200 => true ) as $free => $some ) {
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
				old_state( array( 'again' => 0 ) );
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
		same( "free $free: with all proofs of a night", true, $most <= max( 0, $free - 50 ) );
		same( "free $free: it ends", $many > 24 || ! $some ? 'space' : '', $O::state()['stop'] );
	} );
}

// One proof is not the whole night.
oldpics( 'again in the same night', static function () use ( $P ) {
	$O     = 'GuardNgin_Old_Pictures';
	$d     = $O::$disk;
	$asked = 0;
	$GLOBALS['server'] = static function () use ( &$asked ) {
		++$asked;
		return array( 'code' => 200, 'headers' => array(), 'body' => 'x' );
	};
	for ( $id = 20; $id < 26; $id++ ) {
		$file = noise( "2020/$id.jpg" );
		attachment( $id, "2020/$id.jpg", array(), 900 * DAY_IN_SECONDS );
	}
	part();
	same( 'again: the first proof', array( 61.0, 11 * MB_IN_BYTES, 0, 0 ), array( $d->wrote, $O::state()['limit'], $O::state()['tries'], copies_made() ) );
	old_state( array( 'limit' => 5 * MB_IN_BYTES ) );
	for ( $n = 0; $n < 9 && $O::state()['limit']; $n++ ) {
		$more = part();
	}
	$s = $O::state();
	$n = copies_made();
	same( 'again: used up, more to do tonight', array( true, true, '', 0, 1 ), array( $more, $n > 0 && $n < 12, $s['stop'], $s['limit'], $s['proofs'] ) );
	old_state( array( 'again' => time() + 60 ) );
	$asked  = 0;
	$before = $d->wrote;
	same( 'again: a pause is a pause', array( true, 0, $before, $n ), array( part(), $asked, $d->wrote, copies_made() ) );
	old_state( array( 'again' => time() - 1 ) );
	same( 'again: then the website is asked, and the space is proved', array( true, 1, true, true, $n ), array( part(), $asked, $d->wrote > $before + 60, $O::state()['limit'] > $O::MOST / 2, copies_made() ) );
	for ( $k = 0; $k < 20 && part(); $k++ ) {
		continue;
	}
	$s   = $O::state();
	$all = array_sum( array_map( 'filesize', glob( $GLOBALS['uploads'] . '/2020/*.webp' ) ) );
	same( 'again: all is done in one night', array( 12, 9, $all ), array( copies_made(), $s['done'], $s['total'] ) );
	same( 'again: all that was written is counted', (int) ( $d->wrote * MB_IN_BYTES ) + $all, (int) $s['wrote'] );
	// A slow website ends the night, also between two proofs.
	unlink( $file . '.webp' );
	delete_post_meta( 25, $P::SAVED );
	old_state( array( 'stop' => '', 'limit' => 0, 'again' => 0 ) );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 503, 'headers' => array(), 'body' => '' );
	};
	$before = $d->wrote;
	same( 'again: not when the website has trouble', array( false, 'down', $before ), array( part(), $O::state()['stop'], $d->wrote ) );
} );

// Four large proofs in a night at most, and only while the website is as fast as at its beginning.
oldpics( 'large proofs of a night', static function () {
	$O    = 'GuardNgin_Old_Pictures';
	$d    = $O::$disk;
	$slow = static function ( $seconds ) {
		$GLOBALS['server'] = static function () use ( $seconds ) {
			usleep( (int) ( $seconds * 1000000 ) );
			return array( 'code' => 400, 'headers' => array(), 'body' => '0' );
		};
	};
	attachment( 20, '2020/20.jpg', array(), 900 * DAY_IN_SECONDS );
	noise( '2020/20.jpg' );
	$go = static function () use ( $O, $d ) {
		$all = array();
		for ( $n = 0; $n < 30; $n++ ) {
			$d->wrote = 0;
			$more     = part();
			if ( $d->wrote > 50 ) {
				$all[] = (int) $d->wrote;
			}
			if ( ! $more || $O::state()['again'] > time() ) {
				break;
			}
			// So little that the large picture never fits.
			$O::state()['limit'] && old_state( array( 'limit' => 1000 ) );
		}
		return array( $all, $more, $O::state()['stop'] );
	};
	// The three small ones have their copies.
	part();
	part();
	delete_post_meta( 20, GuardNgin_Pictures::SAVED );
	array_map( 'unlink', glob( $GLOBALS['uploads'] . '/2020/20.jpg.webp' ) );
	later( 1 );
	$O::$disk->wrote = 0;
	list( $all, $more, $stop ) = $go();
	same( 'proofs: four, none larger than 75 MB, and the night is over', array( 4, true, false, 'limit' ), array( count( $all ), max( $all ) <= 75, $more, $stop ) );
	same( 'proofs: also when it is called again', array( false, 'limit' ), array( part(), $O::state()['stop'] ) );
	// The website gets slower in the night, not enough to be "slower than usual".
	later( 1 );
	$slow( 0 );
	part();
	old_state( array( 'limit' => 1000 ) );
	part();
	same( 'proofs: ready for the second one', array( 0, 1 ), array( $O::state()['limit'], $O::state()['proofs'] ) );
	$slow( 0.7 );
	$d->wrote = 0;
	same( 'proofs: not when it is slower than at the beginning', array( true, 0, '', true ), array( part(), $d->wrote, $O::state()['stop'], abs( $O::state()['again'] - time() - GuardNgin_Schedule::REST ) < 3 ) );
	old_state( array( 'again' => 0 ) );
	part();
	old_state( array( 'again' => 0 ) );
	same( 'proofs: after three times it is enough for this night', array( false, 0, 'site' ), array( part(), $d->wrote, $O::state()['stop'] ) );
	// In the middle of a proof.
	later( 1 );
	$slow( 0 );
	update_option( GuardNgin_Schedule::CHAIN, array( 'usual' => 0.05, 'good' => time() ) );
	$slow( 1.1 );
	$d->speed = 2;
	$d->wrote = 0;
	same( 'proofs: stopped at once when the website gets slower', array( false, 'site', true, false, 0 ), array( part(), $O::state()['stop'], $d->wrote >= 4 && $d->wrote < 6, is_file( $GLOBALS['uploads'] . $O::TMP ), $O::state()['wait'] > time() ? 1 : 0 ) );
} );

// GuardNgin is switched off, or deleted, while the file is being written.
oldpics( 'switched off in a proof', static function () {
	$O = 'GuardNgin_Old_Pictures';
	$d = $O::$disk;
	$d->gone = 30;
	same( 'switched off: this says nothing about the space', array( false, '', false, false ), array( part(), $O::state()['stop'], $O::state()['wait'] > time(), is_file( $GLOBALS['uploads'] . $O::TMP ) ) );
	later( 1 );
	$d->gone = 63;
	part();
	$d->gone = 2;
	same( 'switched off: the same in a small one', array( false, '', false ), array( part(), $O::state()['stop'], $O::state()['wait'] > time() ) );
	same( 'switched off: and it goes on', 6, copies_after() );
} );

// Parts that follow each other at once are short.
oldpics( 'half of the time', static function () use ( $P ) {
	$O = 'GuardNgin_Old_Pictures';
	$S = 'GuardNgin_Schedule';
	$d = $O::$disk;
	$L = 'GuardNgin_Lock';
	same( 'half: without the lock of the server a part is a long one', 15, $S::seconds() );
	$L::pool();
	same( 'half: not in a request that calls no other', 15, $S::seconds() );
	$GLOBALS['stub_timer'] = true;
	same( 'half: at night', 2, $S::seconds() );
	at_hour( 13 );
	same( 'half: by day there are five minutes between two parts', 15, $S::seconds() );
	at_hour( 3 );
	same( 'half: no new file after two seconds', array( false, 0 ), array( $P::work( 11, microtime( true ) - 2.1, $P::OLD ), copies_made() ) );
	part();
	$d->wrote = 0;
	part();
	same( 'half: a small proof', array( 8.0, 6 ), array( $d->wrote, copies_made() ) );
	picture( '2020/14.jpg', 900, 700 );
	attachment( 14, '2020/14.jpg', array(), 900 * DAY_IN_SECONDS );
	part();
	same( 'half: that counts for the next parts too', array( 8.0, 7 ), array( $d->wrote, copies_made() ) );
	picture( '2020/15.jpg', 900, 700 );
	attachment( 15, '2020/15.jpg', array(), 900 * DAY_IN_SECONDS );
	old_state( array( 'until' => time() - 1 ) );
	part();
	same( 'half: for a minute', array( 16.0, 8 ), array( $d->wrote, copies_made() ) );
	picture( '2020/16.jpg', 900, 700 );
	attachment( 16, '2020/16.jpg', array(), 900 * DAY_IN_SECONDS );
	old_state( array( 'room' => 10 ) );
	part();
	same( 'half: and not for more than it proved', array( 16.0, 8 ), array( $d->wrote, copies_made() ) );
	part();
	same( 'half: then there is a new one', array( 24.0, 9 ), array( $d->wrote, copies_made() ) );
	$L::leave_pool();
} );

// By day the space of one proof is enough, and a night goes on with what a day or an older version ended.
oldpics( 'from an older version', static function () use ( $P ) {
	$O   = 'GuardNgin_Old_Pictures';
	$old = array( 'night' => time() - HOUR_IN_SECONDS, 'last' => time() - MINUTE_IN_SECONDS, 'seen' => time() - MINUTE_IN_SECONDS, 'limit' => 33554432, 'tries' => 1, 'bytes' => 33000000, 'need' => 2 * MB_IN_BYTES, 'stop' => 'limit', 'wait' => 0, 'pace' => 0.4, 'site' => 0.8, 'counted' => time(), 'place' => 0 );
	at_hour( 13 );
	update_option( $O::STATE, $old );
	same( 'older: by day it stays at its end', array( false, 'limit', 0 ), array( part(), $O::state()['stop'], copies_made() ) );
	at_hour( 3 );
	update_option( $O::STATE, $old );
	same( 'older: this night is over', array( false, 'limit', 0 ), array( night(), $O::state()['stop'], copies_made() ) );
	update_option( $O::STATE, array( 'night' => time() - DAY_IN_SECONDS, 'last' => time() - 22 * HOUR_IN_SECONDS ) + $old );
	same( 'older: and in the next one', array( false, '', 6, array() ), array( night(), $O::state()['stop'], copies_made(), $O::state()['nights'] ) );
	// By day.
	unlink( $GLOBALS['uploads'] . '/2020/11.jpg.webp' );
	unlink( $GLOBALS['uploads'] . '/2020/12.jpg.webp' );
	delete_post_meta( 11, $P::SAVED );
	delete_post_meta( 12, $P::SAVED );
	at_hour( 13 );
	old_state( array( 'limit' => 100, 'bytes' => 0, 'stop' => '' ) );
	same( 'older: by day one proof is enough', array( false, 'limit' ), array( part(), $O::state()['stop'] ) );
} );

// Not more than the next pictures need.
oldpics( 'as much as needed', static function () {
	$O = 'GuardNgin_Old_Pictures';
	$d = $O::$disk;
	foreach ( array( array( 0, 61 ), array( 20 * MB_IN_BYTES, 75 ), array( 3 * MB_IN_BYTES, 68 ), array( 1000, 61 ) ) as $c ) {
		update_option( $O::STATE, array( 'each' => $c[0], 'skim' => -1 ) );
		$d->wrote = 0;
		part();
		same( "needed: {$c[0]} bytes for each of 3 pictures", array( (float) $c[1], ( $c[1] - 50 ) * MB_IN_BYTES ), array( $d->wrote, $O::state()['limit'] ) );
	}
	$d->wrote = 0;
	part();
	same( 'needed: a part with small copies', 8.0, $d->wrote );
	// Killed in a large proof: what was to be written counts.
	later( 1 );
	delete_post_meta( 11, GuardNgin_Pictures::SAVED );
	unlink( $GLOBALS['uploads'] . '/2020/11.jpg.webp' );
	$d->kill = 55;
	try {
		part();
	} catch ( Error $e ) {
		same( 'needed: killed, and counted', true, $O::state()['wrote'] >= 55 * MB_IN_BYTES );
	}
	$d->kill = 0;
} );

// Copies that were made on another computer.
oldpics( 'copies are there already', static function () use ( $P ) {
	$O    = 'GuardNgin_Old_Pictures';
	$up   = $GLOBALS['uploads'];
	$many = 2000;
	for ( $n = 0; $n < $many; $n++ ) {
		$id = 1000 + $n;
		file_put_contents( "$up/2020/p$id.png", 'picture' );
		file_put_contents( "$up/2020/p$id.png.webp", 'copy' );
		attachment( $id, "2020/p$id.png", array(), 900 * DAY_IN_SECONDS );
	}
	update_post_meta( 1001, $P::OLD, array( 'n' => 0, 'tries' => 1 ) );
	// Without space too: nothing has to be written for them.
	$O::$disk->space = 1;
	$began = worked();
	for ( $k = 0; $k < 20 && part(); $k++ ) {
		continue;
	}
	$used = worked() - $began;
	$s    = $O::state();
	same( 'there already: noted, also when the disk is full', array( $many, 3, 'space', 0 ), array( $P::saved()['done'], $P::saved()['all'] - $P::saved()['done'], $s['stop'], $s['done'] ) );
	same( 'there already: quickly, with few questions', array( true, true, true ), array( $used < 60, $k < 8, $GLOBALS['wpdb']->asked < 60 ) );
	same( 'there already: numbers and marks', array( '7|4|4|1', '' ), array( get_post_meta( 1001, $P::SAVED ), get_post_meta( 1001, $P::OLD ) ) );
	same( 'there already: they say nothing about the speed', 0, $O::nights( 3, $s ) );
	// The time ends in the middle: the next part goes on there.
	foreach ( array( 1500, 1501, 1502 ) as $id ) {
		delete_post_meta( $id, $P::SAVED );
	}
	later( 8 );
	$O::$disk->space = 0;
	old_state( array( 'night' => time(), 'last' => time(), 'counted' => time(), 'stop' => '', 'skim' => 1500 ) );
	part();
	same( 'there already: goes on at its place', array( '', '7|4|4|1', -1 ), array( get_post_meta( 1500, $P::SAVED ), get_post_meta( 1501, $P::SAVED ), $O::state()['skim'] ) );
} );

// Pictures and seconds of the nights: how many more?
group( 'old nights', static function () {
	$O   = 'GuardNgin_Old_Pictures';
	$now = time();
	at_hour( 3 );
	$n   = static function ( $left, $nights, $s = array() ) use ( $O, $now ) {
		return $O::nights( $left, $s + array( 'nights' => $nights, 'stop' => '', 'last' => $now, 'seen' => $now, 'night' => $now - 1260, 'end' => 0, 'done' => 0 ) );
	};
	same( 'nights: none yet', 0, $n( 115, array() ) );
	same( 'nights: the first one still runs', 0, $n( 115, array(), array( 'end' => $now, 'done' => 13 ) ) );
	same( 'nights: the first one has stopped', 9, $n( 115, array(), array( 'end' => $now, 'done' => 13, 'stop' => 'site' ) ) );
	at_hour( 7 );
	same( 'nights: the first one is over', 9, $n( 115, array(), array( 'end' => $now, 'done' => 13 ) ) );
	at_hour( 3 );
	same( 'nights: a whole one', 2, $n( 115, array( array( 60, 14400 ) ) ) );
	same( 'nights: a short one and a long one', 2, $n( 115, array( array( 5, 1200 ), array( 60, 14400 ) ) ) );
	same( 'nights: one of two could not work', 4, $n( 115, array( array( 0, 0 ), array( 60, 14400 ) ) ) );
	same( 'nights: exactly', array( 1, 1, 2 ), array( $n( 1, array( array( 60, 14400 ) ) ), $n( 60, array( array( 60, 14400 ) ) ), $n( 61, array( array( 60, 14400 ) ) ) ) );
	same( 'nights: nothing was finished', 0, $n( 115, array( array( 0, 14400 ) ) ) );
	$say = static function ( $s, $done = 13 ) use ( $now ) {
		return GuardNgin_Check_Pictures::judge_progress( array( 'left' => 0, 'done' => $done, 'all' => 128, 'copies' => $done, 'before' => 0, 'after' => 0, 'disk' => 0 ), $s + array( 'stop' => '', 'last' => $now, 'seen' => $now, 'nights' => array( array( 60, 14400 ) ) ) )[0]['detail'];
	};
	same( 'nights: the sentence', 'Each image counts once, with all its sizes. 115 of 128 images wait. About 2 more nights. GuardNgin makes their copies at night, a few at a time.', $say( array() ) );
	same( 'nights: one picture, one night', 44, strpos( $say( array(), 127 ), '1 of 128 images waits. About 1 more night. ' ) );
	same( 'nights: no number yet', 'Each image counts once, with all its sizes. 115 of 128 images wait. GuardNgin makes their copies at night, a few at a time.', $say( array( 'nights' => array() ) ) );
	same( 'nights: by day', 44, strpos( $say( array( 'seen' => $now - 5 * DAY_IN_SECONDS ) ), '115 of 128 images wait. About 2 more days. Nobody opened' ) );
	foreach ( array( 'full' => array( 'stop' => 'space', 'wait' => $now + DAY_IN_SECONDS ), 'folder' => array( 'stop' => 'folder' ), 'it did not run' => array( 'last' => $now - 5 * DAY_IN_SECONDS, 'seen' => $now - 5 * DAY_IN_SECONDS ) ) as $what => $s ) {
		same( "nights: no promise, $what", 0, preg_match( '~About~', $say( $s ) ) );
	}
	$sum = array( 'done' => 13, 'all' => 128 );
	update_option( $O::STATE, array( 'nights' => array( array( 60, 14400 ) ), 'last' => $now, 'seen' => $now, 'done' => 4, 'total' => 5, 'wrote' => 6 ) );
	same( 'nights: command line', array( 'wait' => 115, 'nights' => 2, 'night' => array( 'pictures' => 4, 'copies' => 5, 'written' => 6 ) ), $O::numbers( $sum ) );
	same( 'nights: command line, all done, and no answer', array( array( 0, 0 ), array( null, null ) ), array_map( static function ( $n ) use ( $O ) {
		return array_slice( array_values( $O::numbers( $n ) ), 0, 2 );
	}, array( array( 'done' => 3, 'all' => 3 ), array( 'done' => null, 'all' => null ) ) ) );
	unset( $GLOBALS['zone'] );
} );

oldpics( 'nights are kept', static function () {
	$O = 'GuardNgin_Old_Pictures';
	night();
	same( 'kept: this night', array( 3, array() ), array( $O::state()['done'], $O::state()['nights'] ) );
	for ( $id = 14; $id < 19; $id++ ) {
		later( 1 );
		picture( "2020/$id.jpg", 900, 700 );
		attachment( $id, "2020/$id.jpg", array(), 900 * DAY_IN_SECONDS );
		night();
	}
	same( 'kept: the last three', array( array( 1, 1, 1 ), 1 ), array( array_column( $O::state()['nights'], 0 ), $O::state()['done'] ) );
	later( 1 );
	old_state( array( 'end' => 0, 'stop' => 'space' ) );
	picture( '2020/19.jpg', 900, 700 );
	attachment( 19, '2020/19.jpg', array(), 900 * DAY_IN_SECONDS );
	part();
	same( 'kept: a night with a full disk says nothing', array( 1, 1, 1 ), array_column( $O::state()['nights'], 0 ) );
	later( 1 );
	old_state( array( 'end' => 0, 'stop' => 'site' ) );
	part();
	same( 'kept: one with a slow website does', array( 1, 1, 0 ), array_column( $O::state()['nights'], 0 ) );
} );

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
	same( 'killed: the next run removes the file and begins again', array( true, 61.0, false ), array( part(), $O::$disk->wrote - 60, is_file( $file ) ) );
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
	$began = worked();
	part();
	same( 'in time: home page, count, small proof and pictures', array( true, 6 ), array( $O::$disk->late + worked() - $began <= 45, copies_made() ) );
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
	same( 'few visits: then it looks again', array( 6, true ), array( copies_made(), GuardNgin_Old_Pictures::$disk->wrote > 60 ) );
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
	same( 'large: no room any more, and the disk is too slow for the next proof', array( 'disk', 0, '', '' ), array( $O::state()['stop'], $O::state()['limit'], get_post_meta( 20, $P::LEFT ), get_post_meta( 20, $P::SAVED ) ) );
	old_state( array( 'stop' => '' ) );
	$O::$disk->speed = 0;
	night();
	same( 'large: made after it', true, is_file( "$file.webp" ) );
	// The disk is too slow to prove that much within the time.
	unlink( "$file.webp" );
	delete_post_meta( 20, $P::SAVED );
	$P::$did = array( 'bytes' => 0, 'last' => false, 'room' => $O::LEAST / 2, 'asked' => $O::MOST ) + $P::$did;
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

require_once GUARDNGIN_DIR . 'admin/class-guardngin-ui.php';
require_once GUARDNGIN_DIR . 'admin/class-guardngin-board.php';

// "Make the rest now": a person does not want to wait for the night.
oldpics( 'by hand', static function () use ( $P ) {
	$O = 'GuardNgin_Old_Pictures';
	$N = 'GuardNgin_Pictures_Now';
	at_hour( 13 );
	$GLOBALS['cron'] = array();
	unset( $GLOBALS['options'][ $N::OPTION ] );
	$press = static function () use ( $N ) {
		$lock = GuardNgin_Lock::take();
		$N::start();
		GuardNgin_Lock::give( $lock );
	};
	// What the timer does, until nothing is planned or it has to wait.
	$go = static function ( $parts = 9 ) use ( $P, $O ) {
		while ( $parts-- && wp_next_scheduled( $P::NIGHT ) && wp_next_scheduled( $P::NIGHT ) <= time() + 30 ) {
			$O::$disk->late = 0;
			$O::$disk->from = time();
			$P::night();
		}
		return array( copies_made(), (bool) wp_next_scheduled( $P::NIGHT ), GuardNgin_Pictures_Now::is_on() );
	};
	same( 'hand: nobody pressed it, so nothing by day', array( 0, false, false ), $go() );
	same( 'hand: it can be started', true, $N::may() );
	$press();
	same( 'hand: begins at once, and says so', array( true, true, 'GuardNgin makes the rest now. You can close this page.' ), array( wp_next_scheduled( $P::NIGHT ) <= time(), $N::is_on(), $N::say() ) );
	$go( 1 );
	same( 'hand: by day the next part comes after seconds, not after minutes', true, wp_next_scheduled( $P::NIGHT ) <= time() + max( GuardNgin_Schedule::BREATH, $P::PAUSE ) );
	// The page: the numbers of this moment, not those of the last check.
	$card = static function () {
		return trim( preg_replace( '~\s+~', ' ', strip_tags( str_replace( '<', ' <', GuardNgin_Board::pictures( array() ) ) ) ) ) . ( strpos( GuardNgin_Board::pictures( array() ), 'data-live="1"' ) ? ' (live)' : '' );
	};
	same( 'hand: the page while it works', '0 of 3 images are done GuardNgin makes the rest now. You can close this page. Stop (live)', $card() );
	same( 'hand: all done, and it ends by itself', array( 6, false, false ), $go() );
	same( 'hand: the page after it', 1, preg_match( '~ smaller images for visitors .* before All 3 images are done\.$~', $card() ) );
	same( 'hand: with nothing more to say', array( '', true ), array( $N::why(), $N::was_on() ) );
	same( 'hand: it says nothing about what a night can do', array(), $O::state()['nights'] );

	// "Stop", by day and at night.
	$again = static function () use ( $P, $O ) {
		array_map( 'unlink', glob( $GLOBALS['uploads'] . '/2020/*.webp' ) );
		foreach ( array( 11, 12, 13 ) as $id ) {
			delete_post_meta( $id, $P::SAVED );
		}
		$GLOBALS['cron'] = array();
		unset( $GLOBALS['options'][ GuardNgin_Pictures_Now::OPTION ], $GLOBALS['options'][ $O::STATE ], $GLOBALS['options'][ GuardNgin_Schedule::CHAIN ] );
	};
	foreach ( array( 'by day' => 13, 'at night' => 3 ) as $when => $hour ) {
		at_hour( $hour );
		$again();
		$press();
		$N::stop();
		same( "stop $when: nothing goes on", array( 0, false, false, '' ), array_merge( $go(), array( $N::why() ) ) );
		// In the middle of a part: the home page is asked, and the answer takes so long that somebody presses the button.
		$press();
		$GLOBALS['server'] = static function () use ( $N ) {
			$N::stop();
			return array( 'code' => 200, 'headers' => array(), 'body' => 'x' );
		};
		$P::night();
		$GLOBALS['server'] = static function () {
			return array( 'code' => 200, 'headers' => array(), 'body' => 'x' );
		};
		same( "stop $when: also while a part works", array( false, false ), array( (bool) wp_next_scheduled( $P::NIGHT ), $N::is_on() ) );
	}
	at_hour( 3 );
	$GLOBALS['cron'] = array( $P::NIGHT => time() );
	same( 'stop: the work after the next round goes on', array( 6, false, false ), $go() );
	same( 'stop: and that is a night again', 0, $O::state()['hand'] );

	// What it waits for. It looks again after a minute, and loses nothing.
	at_hour( 13 );
	$cases = array(
		'backup' => static function ( $is ) {
			$GLOBALS['cron'] = $is ? array( time() + 300 => array( 'updraft_backup_resume' => array( 'x' => array( 'args' => array( 1, 'ab' ) ) ) ) ) + $GLOBALS['cron'] : array_filter( $GLOBALS['cron'], 'is_string', ARRAY_FILTER_USE_KEY );
		},
		'update' => static function ( $is ) {
			$GLOBALS['options']['core_updater.lock'] = $is ? time() - 30 : 0;
		},
		'check'  => static function ( $is ) {
			$GLOBALS['options'][ GuardNgin_Runner::ROUND ] = $is ? array( 'started' => time() - 30, 'done' => array(), 'kind' => 'night' ) : array();
		},
	);
	foreach ( $cases as $name => $set ) {
		$again();
		$press();
		$set( true );
		same( "waits: $name", array( $name, 'Waits until the ' . $name . ' is done.' ), array( $N::busy(), $N::say() ) );
		$GLOBALS['cron'][ $P::NIGHT ] = time();
		$is                           = $go( 1 );
		same( "waits: $name, and looks again after a minute", array( array( 0, true, true ), true ), array( $is, abs( $O::state()['again'] - time() - 60 ) < 5 ) );
		$set( false );
		same( "waits: $name, over", '', $N::busy() );
		old_state( array( 'again' => 0 ) );
		$GLOBALS['cron'][ $P::NIGHT ] = time();
		same( "waits: $name, and then it makes them", array( 6, false, false ), $go() );
	}
	// An update that stopped half-way is no reason to wait for ever.
	$GLOBALS['options']['core_updater.lock'] = time() - HOUR_IN_SECONDS;
	file_put_contents( ABSPATH . '.maintenance', '<?php $upgrading = ' . time() . ';' );
	same( 'waits: WordPress is being updated', 'update', $N::busy() );
	touch( ABSPATH . '.maintenance', time() - HOUR_IN_SECONDS );
	clearstatcache();
	same( 'waits: not for an update of an hour ago', '', $N::busy() );
	unlink( ABSPATH . '.maintenance' );
	unset( $GLOBALS['options']['core_updater.lock'] );

	// The end before everything is done, with its reason.
	$why = static function ( $stop ) use ( $N ) {
		$N::over( $stop );
		return $N::why();
	};
	same( 'end: the website does not answer', 'Stopped, because the website did not answer. It goes on by itself at night.', $why( 'down' ) );
	same( 'end: enough for one day', 'That is enough for one day. The rest comes by itself at night.', $why( 'limit' ) );
	same( 'end: nobody would see the copies', 'Stopped, because browsers do not get small copies here at the moment.', $why( 'off' ) );
	same( 'end: a point says it, or a person did it', array( '', '', '', '' ), array_map( $why, array( 'space', 'folder', 'hand', '' ) ) );
	$GLOBALS['options'][ $N::OPTION ] = array( 'on' => 0, 'end' => time() - 2 * DAY_IN_SECONDS, 'why' => 'down' );
	same( 'end: not for ever', array( '', false ), array( $N::why(), $N::was_on() ) );
	$again();
	$press();
	$GLOBALS['server'] = static function () {
		return array( 'code' => 500, 'headers' => array(), 'body' => '' );
	};
	same( 'end: the website is broken, so it ends', array( array( 0, false, false ), 'Stopped, because the website did not answer. It goes on by itself at night.' ), array( $go(), $N::why() ) );
	$GLOBALS['server'] = static function () {
		return array( 'code' => 200, 'headers' => array(), 'body' => 'x' );
	};

	// A night proves the space a few times only, and then it is enough. A person who waits gets all of them.
	$again();
	$press();
	old_state( array( 'proofs' => $O::PROOFS ) );
	same( 'proofs: by hand it goes on after the last one of a night', array( array( 6, false, false ), '' ), array( $go(), $GLOBALS['options'][ $N::OPTION ]['why'] ) );

	// What may be written in one day is one number, for the night and for a person.
	foreach ( array( 19 => true, 21 => false ) as $hours => $same ) {
		$from = time() - $hours * HOUR_IN_SECONDS;
		$again();
		old_state( array( 'last' => $from, 'night' => $from, 'from' => $from, 'wrote' => 700 * MB_IN_BYTES ) );
		$press();
		$s = $O::state();
		same( "limit: $hours hours later it is " . ( $same ? 'the same day' : 'another day' ), array( $same ? 700 * MB_IN_BYTES : 0, true, 1 ), array( $s['wrote'], $same ? $from === $s['from'] : $s['from'] >= time() - MINUTE_IN_SECONDS, $s['hand'] ) );
	}
	$again();
	old_state( array( 'last' => time(), 'night' => time() - 3 * HOUR_IN_SECONDS, 'wrote' => 700 * MB_IN_BYTES ) );
	$press();
	same( 'limit: what the night wrote counts', array( 700 * MB_IN_BYTES, 1 ), array( $O::state()['wrote'], $O::state()['hand'] ) );
	old_state( array( 'wrote' => $O::WRITE ) );
	same( 'limit: the page before it ends', '0 of 3 images are done GuardNgin makes the rest now. You can close this page. Stop (live)', $card() );
	same( 'limit: so it ends, and cannot be started again on this day', array( array( 0, false, false ), 'limit', false ), array( $go(), $GLOBALS['options'][ $N::OPTION ]['why'], $N::may() ) );
	same( 'limit: the page says why, and has no button', '0 of 3 images have a small copy That is enough for one day. The rest comes by itself at night.', $card() );
	at_hour( 3 );
	$GLOBALS['cron'] = array( $P::NIGHT => time() );
	same( 'limit: the night of this day writes nothing more', array( 0, false, false ), $go() );
	later( 1 );
	$GLOBALS['cron'] = array( $P::NIGHT => time() );
	same( 'limit: the next day it is open again', array( true, array( 6, false, false ) ), array( $N::may(), $go() ) );
	// Nobody forgets it: after 20 hours it is a night like all others.
	$GLOBALS['options'][ $N::OPTION ] = array( 'on' => time() - 21 * HOUR_IN_SECONDS );
	same( 'hand: not for ever', false, $N::is_on() );
	// A website where it cannot work has no button.
	unset( $GLOBALS['options'][ $N::OPTION ] );
	GuardNgin_Rules::set_sending( 'no' );
	same( 'hand: not when nobody gets the copies', false, $N::may() );
	GuardNgin_Rules::set_sending( 'yes' );
	// With a constant: in a PHP of its own.
	if ( function_exists( 'shell_exec' ) ) {
		$in = static function ( $name ) {
			$out = (string) shell_exec( 'GN_MAY=1 GN_CHAIN=' . escapeshellarg( "$name," ) . ' ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' oldpics 2>/dev/null' );
			return preg_match( '~MAY:(\w+)~', $out, $m ) ? $m[1] : $out;
		};
		same( 'hand: not where the timed jobs run in the request of a visitor', array( 'yes', 'yes', 'no' ), array( $in( '' ), $in( 'DISABLE_WP_CRON' ), $in( 'ALTERNATE_WP_CRON' ) ) );
	}
	$GLOBALS['cron'] = array();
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
