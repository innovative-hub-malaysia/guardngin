<?php
/**
 * Old pictures: WebP copies for pictures that were there before GuardNgin, slowly and only at night. And what all
 * copies save for visitors.
 *
 * A finished picture has the post meta SAVED. So the place is never lost, and pictures that are added, deleted or made
 * again in between need nothing special: whatever has no SAVED is still to do.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Old_Pictures
 */
class GuardNgin_Old_Pictures {

	/** Option: what this night has done, how fast the server usually is, and the place of the weekly count. */
	const STATE = 'guardngin_old_pictures';

	/** After this pause it is another night. Also after 20 hours, when something calls us all day. */
	const PAUSE = 4 * HOUR_IN_SECONDS;

	/** Bytes: free space that must stay when the server gives a number for it. */
	const FREE = 1024 * MB_IN_BYTES;

	/**
	 * Bytes: what one part of the proof writes on a slow disk, and what stays free between two parts. See prove().
	 */
	const PIECE = 10 * MB_IN_BYTES;
	const GAP   = 5 * MB_IN_BYTES;
	const TMP   = '/guardngin-space.tmp';

	/** After so many days without work at night, small parts are allowed by day. */
	const NIGHTS = 3;

	/**
	 * Bytes that must be free before the first copy of a night. The copies of the night take half of it, the rest stays
	 * for emails, orders and backups. Smaller only in tests.
	 *
	 * @var int
	 */
	public static $proof = 100 * MB_IN_BYTES;

	/**
	 * Seconds after which one part of the proof writes no other piece. Another value only in tests.
	 *
	 * @var int
	 */
	public static $burst = 2;

	/** So many times slower than usual = the server is busy. */
	const SLOW = 3;

	/** Time that one file costs besides its pixels, as millions of pixels. */
	const EACH = 0.1;

	/**
	 * One part of the night. See GuardNgin_Pictures::old().
	 *
	 * @param int  $until Unix time.
	 * @param bool $day   By day: one picture, and no space is held between two parts.
	 * @return bool More to do tonight?
	 */
	public static function run( $until, $day = false ) {
		if ( GuardNgin_Runner::readonly() ) {
			// From before it was switched to this.
			self::release();
			return false;
		}
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			return true;
		}
		$s  = self::state();
		$go = false;
		try {
			if ( ! self::may() ) {
				return false;
			}
			$go        = self::part( $s, $until, $day );
			$s['last'] = time();
			$s['seen'] = $day ? $s['seen'] : time();
			update_option( self::STATE, $s, false );
			return $go;
		} finally {
			if ( ! $go ) {
				self::release();
			}
			GuardNgin_Lock::give( $lock );
		}
	}

	/**
	 * Only where browsers really get the copies, and nobody else works on the pictures.
	 *
	 * @return bool
	 */
	public static function may() {
		return ! GuardNgin_Runner::readonly() && 'yes' === GuardNgin_Rules::sending() && GuardNgin_Pictures::engine() && ! GuardNgin_Pictures::others();
	}

	/**
	 * May it work by day? Only when nothing ran for some nights, because nobody opens this website at night. And never
	 * in a request that a visitor waits for: with ALTERNATE_WP_CRON the timed jobs run in one.
	 *
	 * @return bool
	 */
	public static function by_day() {
		if ( ! wp_doing_cron() || ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ) || ! self::may() ) {
			return false;
		}
		$s = self::state();
		if ( ! $s['seen'] ) {
			// The first time: wait for the nights.
			$s['seen'] = time();
			update_option( self::STATE, $s, false );
		}
		return $s['seen'] < time() - self::NIGHTS * DAY_IN_SECONDS;
	}

	/**
	 * The disk did not take a file: no old pictures for a week.
	 */
	public static function full() {
		update_option( self::STATE, array( 'stop' => 'space', 'wait' => time() + WEEK_IN_SECONDS ) + self::state(), false );
	}

	/**
	 * What is stored about the job.
	 *
	 * @return array night, last, seen, bytes, proved, stop, wait, pace, site, counted, place.
	 */
	public static function state() {
		return (array) get_option( self::STATE, array() ) + array(
			'night'   => 0,  // Start of this night.
			'last'    => 0,  // End of the last part.
			'seen'    => 0,  // When it last ran at night.
			'bytes'   => 0,  // New copies of this night.
			'proved'  => false, // Is it proved for this night that there is space?
			'stop'    => '', // Why it stopped for this night: space, folder, limit, slow, site. Empty = not stopped.
			'wait'    => 0,  // The disk was full: nothing is written before this time.
			'pace'    => 0,  // Usual seconds for a million pixels.
			'site'    => 0,  // Usual seconds for the home page.
			'counted' => 0,  // End of the last weekly count.
			'place'   => 0,  // Place in the weekly count.
		);
	}

	/**
	 * The work of run().
	 *
	 * @param array $s     State, changed here.
	 * @param int   $until Unix time.
	 * @param bool  $day   See run().
	 * @return bool
	 */
	private static function part( &$s, $until, $day ) {
		if ( $s['last'] < time() - self::PAUSE || $s['night'] < time() - 20 * HOUR_IN_SECONDS ) {
			$s = array( 'night' => time(), 'bytes' => 0, 'proved' => false, 'stop' => '' ) + $s;
		}
		if ( $s['stop'] ) {
			return false;
		}
		if ( $s['wait'] < time() && GuardNgin_Pictures::queue( 1 ) ) {
			// New uploads go first. They have their own timer. When that is lost, for example in a copy of the website, it
			// would never come again by itself.
			GuardNgin_Pictures::plan( MINUTE_IN_SECONDS );
			return true;
		}
		$next = self::next();
		$due  = $s['counted'] < time() - WEEK_IN_SECONDS;
		if ( ! $next && ! $due ) {
			return false;
		}
		if ( $until - time() < GuardNgin_Pictures::SECONDS ) {
			return true;
		}
		$s['stop'] = self::busy( $s, $until );
		if ( $s['stop'] ) {
			return false;
		}
		$start = min( microtime( true ), $until - GuardNgin_Pictures::SECONDS );
		if ( $due && ! self::recount( $s, $start ) ) {
			return true;
		}
		// The count can find a copy that is gone.
		$next = $next ? $next : self::next();
		if ( ! $next ) {
			return false;
		}
		wp_raise_memory_limit( 'image' );
		GuardNgin_Pictures::$did = array( 'bytes' => 0, 'files' => 0, 'size' => 0, 'seconds' => 0, 'full' => false );
		$did                     = &GuardNgin_Pictures::$did;
		$before                  = $s['bytes'];
		do {
			$s['stop'] = self::space( $s, $start );
			if ( 'later' === $s['stop'] ) {
				// By day nobody may come for hours, so nothing is held until then.
				$s['stop'] = $day ? 'slow' : '';
				return ! $day;
			}
			if ( $s['stop'] ) {
				break;
			}
			if ( microtime( true ) - $start > GuardNgin_Pictures::SECONDS / 2 ) {
				// A slow disk: the pictures get the next part, with all its time.
				return true;
			}
			$done       = GuardNgin_Pictures::work( $next, $start, GuardNgin_Pictures::OLD );
			$s['bytes'] = $before + $did['bytes'];
			if ( $did['full'] ) {
				$s['stop'] = 'space';
				$s['wait'] = time() + WEEK_IN_SECONDS;
			}
			$next = $done ? self::next() : $next;
		} while ( ! $day && $done && $next && ! $s['stop'] && microtime( true ) - $start < GuardNgin_Pictures::SECONDS / 2 );
		$s['stop'] = $s['stop'] ? $s['stop'] : self::slow( $s, $did );
		return $next && ! $s['stop'];
	}

	/**
	 * Does the website answer slowly at this moment? Asks the home page past the page cache.
	 *
	 * @param array $s     State, changed here.
	 * @param int   $until Unix time. The question has no more time than this, with one redirect.
	 * @return string site, or empty.
	 */
	private static function busy( &$s, $until ) {
		$start = microtime( true );
		$r     = GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), home_url( '/' ) ), array( 'timeout' => max( 1, min( 10, ( $until - time() ) / 2 ) ), 'redirection' => 1 ) );
		$time  = microtime( true ) - $start;
		if ( ! $r['code'] || $r['code'] >= 500 ) {
			return 'site';
		}
		$bad       = self::is_slow( $time, $time, $s['site'] );
		$s['site'] = self::usual( $s['site'], $time );
		return $bad ? 'site' : '';
	}

	/**
	 * Was this part much slower than usual?
	 *
	 * @param array $s   State, changed here.
	 * @param array $did Files, millions of pixels and seconds.
	 * @return string slow, or empty.
	 */
	private static function slow( &$s, $did ) {
		if ( ! $did['files'] ) {
			return '';
		}
		$pace      = $did['seconds'] / ( $did['size'] + self::EACH * $did['files'] );
		$bad       = self::is_slow( $did['seconds'], $pace, $s['pace'] );
		$s['pace'] = self::usual( $s['pace'], $pace );
		return $bad ? 'slow' : '';
	}

	/**
	 * Much slower than usual? Under two seconds that says nothing.
	 *
	 * @param float $seconds How long it took.
	 * @param float $new     This time.
	 * @param float $usual   Usual, 0 = not known.
	 * @return bool
	 */
	public static function is_slow( $seconds, $new, $usual ) {
		return $usual > 0 && $seconds > 2 && $new > self::SLOW * $usual;
	}

	/**
	 * A slow average. A server that stays slower is the usual one after some nights.
	 *
	 * @param float $old Until now, 0 = nothing yet.
	 * @param float $new This time.
	 * @return float
	 */
	private static function usual( $old, $new ) {
		return round( $old ? 0.8 * $old + 0.2 * $new : $new, 4 );
	}

	/**
	 * May one more picture get its copies?
	 *
	 * @param array $s     State, changed here.
	 * @param float $start Start of this part.
	 * @return string limit = enough for this night, space = not enough space, folder = PHP may not write in uploads,
	 *                later = the proof needs another part, empty = go on.
	 */
	private static function space( &$s, $start ) {
		if ( $s['bytes'] >= self::$proof / 2 ) {
			return 'limit';
		}
		$dir = wp_get_upload_dir()['basedir'];
		// phpcs:disable WordPress.PHP.NoSilencedErrors -- can be closed for PHP.
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false;
		$all  = function_exists( 'disk_total_space' ) ? @disk_total_space( $dir ) : false;
		// phpcs:enable
		if ( self::short( $free, $all ) || $s['wait'] > time() ) {
			return 'space';
		}
		if ( $s['proved'] ) {
			return '';
		}
		if ( ! is_writable( $dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return 'folder';
		}
		$ok = self::prove( $start );
		if ( null === $ok ) {
			return 'later';
		}
		$s['proved'] = $ok;
		$s['wait']   = $ok ? 0 : time() + WEEK_IN_SECONDS;
		return $ok ? '' : 'space';
	}

	/**
	 * Do the numbers of the server say that space is short? Some servers give nonsense: then they say nothing. But a
	 * possible number that is too small for the proof counts on every disk: then the disk is not filled to try it.
	 *
	 * @param float|false $free Free bytes.
	 * @param float|false $all  Bytes of the disk.
	 * @return bool
	 */
	public static function short( $free, $all ) {
		return $free > 0 && ( ( $all > 2 * self::FREE && $free < self::FREE ) || ( $free <= $all && $free < self::$proof ) );
	}

	/**
	 * Prove that there is space for this night. The limit of a hosting account is in no number that PHP can read, and
	 * small servers have such limits too. So a file has to become as large as $proof. Then it goes.
	 *
	 * An account may write only 1 or 2 MB a second on many shared servers, and its visitors wait for the same disk. So
	 * a slow disk gets one PIECE per part. Between two parts the file is GAP bytes smaller than what was proved, so the
	 * website is never without space because of it.
	 *
	 * @param float $start Start of this part.
	 * @return bool|null Null = so far there is space, the next part goes on.
	 */
	public static function prove( $start ) {
		$file = wp_get_upload_dir()['basedir'] . self::TMP;
		if ( is_link( $file ) ) {
			return false;
		}
		clearstatcache( true, $file );
		$size  = is_file( $file ) ? filesize( $file ) : 0;
		$part  = random_bytes( MB_IN_BYTES );
		$began = microtime( true );
		$ok    = true;
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- the size is compared.
		$f = @fopen( $file, 'ab' );
		do {
			for ( $n = 0; $f && $ok && $n < self::PIECE && $size < self::$proof; $n += MB_IN_BYTES ) {
				$ok    = MB_IN_BYTES === @fwrite( $f, $part );
				$size += MB_IN_BYTES;
			}
			$ok   = $f && $ok && @fflush( $f );
			$more = $ok && $size < self::$proof;
		} while ( $more && microtime( true ) - $began < self::$burst && microtime( true ) - $start < GuardNgin_Pictures::SECONDS / 2 );
		if ( $more ) {
			// Also when it cannot be made smaller: then nothing is held.
			$ok    = @ftruncate( $f, $size - self::GAP );
			$size -= self::GAP;
		}
		$ok = $f && @fclose( $f ) && $ok;
		// phpcs:enable
		clearstatcache( true, $file );
		$ok = $ok && is_file( $file ) && filesize( $file ) === $size;
		if ( $ok && $more ) {
			return null;
		}
		self::release();
		return $ok;
	}

	/**
	 * Give the held space back: when the proof is complete, in the morning, and when anything stops the work.
	 */
	public static function release() {
		$file = wp_get_upload_dir()['basedir'] . self::TMP;
		if ( is_file( $file ) || is_link( $file ) ) {
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * Who may upload, among the authors of the pictures. Files that visitors sent have no author, or a customer: those
	 * are never touched, as with new uploads.
	 *
	 * @return string Numbers for a list in SQL. "-1" = nobody.
	 */
	private static function staff() {
		global $wpdb;
		$out = array( -1 );
		foreach ( $wpdb->get_col( "SELECT DISTINCT post_author FROM $wpdb->posts WHERE post_type = 'attachment' AND post_author > 0" ) as $id ) {
			if ( user_can( (int) $id, 'upload_files' ) ) {
				$out[] = (int) $id;
			}
		}
		return implode( ',', $out );
	}

	/**
	 * The next picture without numbers: first the one that was started, then the newest.
	 *
	 * @return int Attachment, 0 = all are done.
	 */
	public static function next() {
		global $wpdb;
		$staff = self::staff();
		// phpcs:disable WordPress.DB.PreparedSQL -- $staff has only numbers.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM $wpdb->posts p
				LEFT JOIN $wpdb->postmeta s ON s.post_id = p.ID AND s.meta_key = %s
				LEFT JOIN $wpdb->postmeta o ON o.post_id = p.ID AND o.meta_key = %s
				WHERE p.post_type = 'attachment' AND p.post_mime_type IN ( 'image/jpeg', 'image/png' ) AND p.post_author IN ( $staff ) AND s.meta_id IS NULL
				ORDER BY o.meta_id IS NULL, p.ID DESC LIMIT 1",
				GuardNgin_Pictures::SAVED,
				GuardNgin_Pictures::OLD
			)
		);
		// phpcs:enable
	}

	/**
	 * Note the numbers of one picture: bytes that visitors get without and with copies, bytes of all its copies, and how
	 * many of its files have one.
	 *
	 * @param int $id Attachment.
	 */
	public static function count( $id ) {
		$now = self::is_double( $id ) ? '-' : implode( '|', self::measure( $id ) );
		if ( (string) get_post_meta( $id, GuardNgin_Pictures::SAVED, true ) !== $now ) {
			update_post_meta( $id, GuardNgin_Pictures::SAVED, $now );
		}
	}

	/**
	 * Is the same file counted already with another entry of the media library?
	 *
	 * @param int $id Attachment.
	 * @return bool
	 */
	private static function is_double( $id ) {
		global $wpdb;
		$file = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( '' === $file ) {
			return false;
		}
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT f.meta_value AS file, s.meta_value AS saved FROM $wpdb->postmeta f JOIN $wpdb->postmeta s ON s.post_id = f.post_id AND s.meta_key = %s WHERE f.meta_key = '_wp_attached_file' AND f.meta_value = %s AND f.post_id <> %d", GuardNgin_Pictures::SAVED, $file, $id ) ) as $row ) {
			// The database can take capital and small letters for the same.
			if ( $row->file === $file && '-' !== $row->saved ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Measure the files of one picture.
	 *
	 * @param int $id Attachment.
	 * @return array Bytes before, after, of the copies, and number of copies.
	 */
	private static function measure( $id ) {
		$meta = wp_get_attachment_metadata( $id, true );
		$seen = array( wp_basename( (string) get_attached_file( $id ) ) );
		foreach ( isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array() as $size ) {
			$seen[] = isset( $size['file'] ) ? $size['file'] : '';
		}
		$out = array( 0, 0, 0, 0 );
		foreach ( GuardNgin_Pictures::files( $id ) as $file ) {
			clearstatcache( true, $file );
			clearstatcache( true, $file . '.webp' );
			if ( ! is_file( $file ) ) {
				continue;
			}
			$old  = filesize( $file );
			$copy = is_file( $file . '.webp' ) ? filesize( $file . '.webp' ) : 0;
			$new  = $copy ? $copy : $old;
			// The large original and sizes from before an edit are on no page.
			if ( in_array( wp_basename( $file ), $seen, true ) ) {
				$out[0] += $old;
				// A little smaller counts as the same. Larger, made by something else, counts as it is.
				$out[1] += $new > GuardNgin_Pictures::GAIN * $old ? max( $old, $new ) : $new;
			}
			$out[2] += $copy;
			$out[3] += $copy ? 1 : 0;
		}
		return $out;
	}

	/**
	 * Once a week: measure all finished pictures again, because files can change without WordPress, for example by FTP. A
	 * picture that is not the same any more, or of which a copy is gone, gets its turn again.
	 *
	 * @param array $s     State, changed here.
	 * @param float $start Start of this part.
	 * @return bool False when the time is up. The next part goes on.
	 */
	private static function recount( &$s, $start ) {
		global $wpdb;
		do {
			$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = %s AND post_id > %d ORDER BY post_id LIMIT 50", GuardNgin_Pictures::SAVED, $s['place'] ) ) );
			_prime_post_caches( $ids, false, true );
			foreach ( $ids as $id ) {
				if ( microtime( true ) - $start > GuardNgin_Pictures::SECONDS / 2 ) {
					return false;
				}
				$gone = 'attachment' !== get_post_type( $id );
				if ( ! $gone && self::is_other( $id ) ) {
					// Copies that show the picture from before.
					GuardNgin_Pictures::drop_old_copies( $id );
					$gone = true;
				}
				if ( GuardNgin_Pictures::again( $id ) || $gone || self::lacks( $id ) ) {
					delete_post_meta( $id, GuardNgin_Pictures::SAVED );
				} else {
					self::count( $id );
				}
				$s['place'] = $id;
			}
		} while ( $ids );
		$s['place']   = 0;
		$s['counted'] = time();
		return true;
	}

	/**
	 * Do its files have other sizes than at the last count?
	 *
	 * @param int $id Attachment.
	 * @return bool
	 */
	private static function is_other( $id ) {
		$saved = explode( '|', (string) get_post_meta( $id, GuardNgin_Pictures::SAVED, true ) );
		return isset( $saved[1] ) && self::measure( $id )[0] !== (int) $saved[0];
	}

	/**
	 * Was there a copy that is gone now?
	 *
	 * @param int $id Attachment.
	 * @return bool
	 */
	private static function lacks( $id ) {
		$made = (array) get_post_meta( $id, GuardNgin_Pictures::COPIES, true );
		foreach ( GuardNgin_Pictures::files( $id ) as $file ) {
			if ( isset( $made[ wp_basename( $file ) ] ) && ! file_exists( $file . '.webp' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The totals. They are added up from the numbers of the pictures each time, so a deleted picture is never in them.
	 *
	 * All = pictures that have numbers, or may get them. So a finished picture stays in both, also when its author may not
	 * upload any more. Some plugins for languages have several entries for one file: that is one picture.
	 *
	 * @return array See GuardNgin_Pictures::saved().
	 */
	public static function saved() {
		global $wpdb;
		$out   = array( 'done' => 0, 'all' => 0, 'left' => 0, 'before' => 0, 'after' => 0, 'copies' => 0, 'disk' => 0, 'sent' => 'yes' === GuardNgin_Rules::sending() );
		$staff = explode( ',', self::staff() );
		$files = array();
		$last  = 0;
		do {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID AS id, p.post_author AS author, f.meta_value AS file, s.meta_value AS saved FROM $wpdb->posts p
					JOIN $wpdb->postmeta f ON f.post_id = p.ID AND f.meta_key = '_wp_attached_file'
					LEFT JOIN $wpdb->postmeta s ON s.post_id = p.ID AND s.meta_key = %s
					WHERE p.post_type = 'attachment' AND p.post_mime_type IN ( 'image/jpeg', 'image/png' ) AND p.ID > %d
					ORDER BY p.ID LIMIT 2000",
					GuardNgin_Pictures::SAVED,
					$last
				)
			);
			if ( $wpdb->last_error ) {
				return array( 'done' => null, 'all' => null, 'left' => null ) + $out;
			}
			foreach ( $rows as $row ) {
				$key = md5( $row->file, true );
				$is  = null !== $row->saved ? 2 : ( in_array( (string) $row->author, $staff, true ) ? 1 : 0 );
				// The same entry two times, when something wrote its file name twice.
				$again         = $last === (int) $row->id;
				$last          = (int) $row->id;
				$files[ $key ] = max( $is, isset( $files[ $key ] ) ? $files[ $key ] : 0 );
				$n             = array_map( 'intval', explode( '|', (string) $row->saved ) );
				if ( 4 === count( $n ) && ! $again ) {
					$out['before'] += $n[0];
					$out['after']  += $n[1];
					$out['disk']   += $n[2];
					$out['copies'] += $n[3] ? 1 : 0;
				}
			}
		} while ( $rows );
		$n           = array_count_values( $files ) + array( 0, 0, 0 );
		$out['done'] = $n[2];
		$out['all']  = $n[1] + $n[2];
		$out['left'] = $n[0];
		return $out;
	}
}
