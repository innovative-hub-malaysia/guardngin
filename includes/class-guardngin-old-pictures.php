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

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-clock.php';
require_once __DIR__ . '/class-guardngin-pictures-now.php';

/**
 * Class GuardNgin_Old_Pictures
 */
class GuardNgin_Old_Pictures {

	/** Option: what this night has done, how fast the server usually is, and the place of the weekly count. */
	const STATE = 'guardngin_old_pictures';

	/** After this pause it is another night. Also after 20 hours, when something calls us all day. */
	const PAUSE = 4 * HOUR_IN_SECONDS;

	/** Bytes: free space that must stay when the server gives a number for it: on a large disk, and on any disk. */
	const FREE  = 1024 * MB_IN_BYTES;
	const SMALL = 100 * MB_IN_BYTES;

	/**
	 * Bytes: what the copies leave alone, and the largest proof. The difference is for the copies of this night. And how many
	 * such proofs there are in one night. See large().
	 */
	const KEEP   = 50 * MB_IN_BYTES;
	const LARGE  = 75 * MB_IN_BYTES;
	const PROOFS = 4;

	/** So often in a night the website may be slower than usual. Then it is enough for this night. */
	const LATE = 3;

	/** Bytes in one night at most, of all that is written: copies and proofs. Some servers count that. */
	const WRITE = 2048 * MB_IN_BYTES;

	/** Bytes that are proved to be free before each part: at least and at most. The part writes half of it. See prove(). */
	const LEAST = 4 * MB_IN_BYTES;
	const MOST  = 20 * MB_IN_BYTES;
	const TMP   = '/guardngin-space.tmp';

	/** After so many days without work at night, it also works by day. */
	const NIGHTS = 3;

	/**
	 * Only for tests: writes the file of prove() and has a clock of its own.
	 *
	 * @var object|null
	 */
	public static $disk = null;

	/**
	 * Bytes that prove() wrote in this request.
	 *
	 * @var int
	 */
	private static $wrote = 0;

	/** So many times slower than usual = the server is busy. */
	const SLOW = 3;

	/** Time that one file costs besides its pixels, as millions of pixels. */
	const EACH = 0.1;

	/**
	 * One part of the night. See GuardNgin_Pictures::old().
	 *
	 * @param int $until Unix time.
	 * @return bool More to do tonight?
	 */
	public static function run( $until ) {
		if ( GuardNgin_Site::readonly() ) {
			// From before it was switched to this.
			self::release();
			return false;
		}
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			return true;
		}
		try {
			// PHP can be killed while the file is there.
			self::release();
			if ( ! self::may() ) {
				return false;
			}
			$s  = self::state();
			$go = self::part( $s, $until );
			self::save( $s );
			return $go;
		} finally {
			GuardNgin_Lock::give( $lock );
		}
	}

	/**
	 * Save the state after a part, and before work that can take PHP down.
	 *
	 * @param array $s State, changed here.
	 */
	private static function save( &$s ) {
		$s['last'] = time();
		$s['seen'] = GuardNgin_Clock::is_night() ? $s['last'] : $s['seen'];
		update_option( self::STATE, $s, false );
	}

	/**
	 * Time.
	 *
	 * @return float
	 */
	private static function now() {
		return self::$disk ? self::$disk->now() : microtime( true );
	}

	/**
	 * Only where browsers really get the copies, and nobody else works on the pictures.
	 *
	 * @return bool
	 */
	public static function may() {
		return ! GuardNgin_Site::readonly() && 'yes' === GuardNgin_Rules::sending() && GuardNgin_Pictures::engine() && ! GuardNgin_Pictures::others();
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
	 * @return array See the list.
	 */
	public static function state() {
		return (array) get_option( self::STATE, array() ) + array(
			'night'   => 0,  // Start of this night.
			'last'    => 0,  // End of the last part.
			'seen'    => 0,  // When it last ran at night.
			'limit'   => 0,  // Bytes that may be written until the next large proof. 0 = it was not made yet.
			'tries'   => 0,  // Large proofs that were begun one after the other, without an end.
			'bytes'   => 0,  // New copies since the large proof.
			'proofs'  => 0,  // Large proofs of this night.
			'room'    => 0,  // Bytes that the last small proof still allows.
			'until'   => 0,  // So long it counts.
			'again'   => 0,  // The website was slower than usual: not before this time.
			'late'    => 0,  // How often that was in this night.
			'speed'   => 0,  // Seconds of the answer of the website at the beginning of this night.
			'total'   => 0,  // New copies of this night.
			'wrote'   => 0,  // All that was written in this night: copies and proofs.
			'part'    => 0,  // New copies since the last small proof. So much the next one needs.
			'done'    => 0,  // Pictures that were finished in this night, without those that had all copies already.
			'end'     => 0,  // When this night did its last work.
			'each'    => 0,  // Bytes of the copies of one picture, usually. 0 = not known.
			'skim'    => 0,  // Place in the search for pictures that have all copies already. -1 = done for this night.
			'nights'  => array(), // The last nights: pictures and seconds of each. See nights().
			'need'    => 0,  // A copy was larger than its part had proved: the next one proves this much.
			'stop'    => '', // Why it stopped for this night: space, folder, limit, disk, killed, slow, site, down. Empty = not stopped. limit = PROOFS or WRITE.
			'wait'    => 0,  // The disk was full: nothing is written before this time.
			'hand'    => 0,  // 1 = this "night" was started by a person, see GuardNgin_Pictures_Now.
			'from'    => 0,  // Since when "wrote" counts, when a person started a run in between.
			'pace'    => 0,  // Usual seconds for a million pixels.
			'counted' => 0,  // End of the last weekly count.
			'place'   => 0,  // Place in the weekly count.
		);
	}

	/**
	 * The work of run().
	 *
	 * @param array $s     State, changed here.
	 * @param int   $until Unix time.
	 * @return bool
	 */
	private static function part( &$s, $until ) {
		// Space that was proved and not used yet is good until the next night, also when nobody comes for some hours.
		$ready = $s['limit'] && ! $s['bytes'] && ! $s['stop'];
		$on    = GuardNgin_Pictures_Now::is_on();
		if ( ( $s['hand'] && ! $on ) || ( $s['last'] < time() - self::PAUSE && ! $ready ) || $s['night'] < time() - 20 * HOUR_IN_SECONDS ) {
			$s = self::another( $s, $on );
		}
		if ( $s['stop'] ) {
			return false;
		}
		$next = self::next();
		$due  = $s['counted'] < time() - WEEK_IN_SECONDS;
		if ( ! $next && ! $due ) {
			return false;
		}
		if ( $until - time() < GuardNgin_Pictures::SECONDS || $s['again'] > time() ) {
			return true;
		}
		if ( $s['hand'] && '' !== GuardNgin_Pictures_Now::busy() ) {
			$s['again'] = time() + MINUTE_IN_SECONDS;
			return true;
		}
		$feels = GuardNgin_Schedule::feels( false, $until - time() );
		if ( $feels ) {
			return self::late( $s, $feels );
		}
		$s['speed'] = $s['speed'] ? $s['speed'] : max( 0.001, GuardNgin_Schedule::took() );
		$most = GuardNgin_Schedule::seconds();
		if ( $until - self::now() < GuardNgin_Pictures::SECONDS ) {
			return true;
		}
		if ( $next && $s['skim'] >= 0 ) {
			// These need no space, so they do not wait for it.
			if ( ! self::skim( $s, min( self::now() + min( 10, $most ), $until - GuardNgin_Pictures::SECONDS ) ) ) {
				return true;
			}
			$next = self::next();
			if ( ! $next && ! $due ) {
				return false;
			}
		}
		if ( $next && ! $s['limit'] && ! self::space( $s ) ) {
			return self::large( $s, $until );
		}
		if ( $due && ! self::recount( $s, min( self::now(), $until - GuardNgin_Pictures::SECONDS ), min( GuardNgin_Pictures::SECONDS / 2, $most ) ) ) {
			return true;
		}
		// The count can find a copy that is gone.
		$next = $next ? $next : self::next();
		if ( ! $next ) {
			return false;
		}
		$s['stop'] = self::space( $s );
		if ( $s['stop'] ) {
			return false;
		}
		$left = $until - self::now();
		if ( ! $s['limit'] || $left < GuardNgin_Pictures::SECONDS ) {
			return true;
		}
		if ( $s['need'] || $s['room'] <= 0 || $s['until'] <= time() || $s['until'] > time() + MINUTE_IN_SECONDS ) {
			// Not more than the next parts need, when they are like the last ones. It grows by itself when that was too little.
			$need = max( self::LEAST, $s['need'] );
			$n    = self::prove( $need, max( $need, min( self::MOST, max( 2 * self::LEAST, 3 * $s['part'] ) ) ), min( 10, $left / 2 ), 4 );
			$s['wrote'] += self::$wrote;
			if ( null === $n ) {
				return false;
			}
			if ( false === $n ) {
				$s['stop'] = 'space';
				$s['wait'] = time() + WEEK_IN_SECONDS;
				return false;
			}
			if ( $n < self::LEAST ) {
				$s['stop'] = 'disk';
				return false;
			}
			// Never more than half of the proof. It counts for a minute: many short parts do not need one each.
			$s['room']  = (int) ( $n / 2 );
			$s['until'] = time() + MINUTE_IN_SECONDS;
			$s['part']  = 0;
		}
		// And never more than what is left of the large one.
		$rest = max( 0, $s['limit'] - $s['bytes'] );
		wp_raise_memory_limit( 'image' );
		GuardNgin_Pictures::$did = array( 'bytes' => 0, 'files' => 0, 'size' => 0, 'seconds' => 0, 'full' => false, 'room' => min( $s['room'], $rest ), 'last' => $rest < $s['room'], 'asked' => $s['need'], 'need' => 0 );
		$did                     = &GuardNgin_Pictures::$did;
		$was                     = $s;
		// work() counts from here, and has less time when the rest of this part took long.
		$start = microtime( true ) - max( 0, GuardNgin_Pictures::SECONDS - ( $until - self::now() ) );
		do {
			$files      = $did['files'];
			$begun      = get_post_meta( $next, GuardNgin_Pictures::OLD, true );
			$done       = GuardNgin_Pictures::work( $next, $start, GuardNgin_Pictures::OLD );
			$s['bytes'] = $was['bytes'] + $did['bytes'];
			$s['total'] = $was['total'] + $did['bytes'];
			$s['part']  = $was['part'] + $did['bytes'];
			$s['room']  = $was['room'] - $did['bytes'];
			$s['need']  = $did['need'];
			$s['done'] += $done && ( $begun || $did['files'] > $files ) ? 1 : 0;
			if ( $did['full'] ) {
				$s['stop'] = 'space';
				$s['wait'] = time() + WEEK_IN_SECONDS;
			}
			$next = $done ? self::next() : $next;
		} while ( $done && $next && $s['bytes'] < $s['limit'] && microtime( true ) - $start < min( GuardNgin_Pictures::SECONDS / 2, $most ) );
		// A new upload has no such limit.
		$did['room'] = null;
		$s['wrote'] += $did['bytes'];
		$s['end']    = $did['files'] ? time() : $s['end'];
		$s['each']   = $s['done'] > 2 ? (int) ( $s['total'] / $s['done'] ) : $s['each'];
		$s['stop']   = $s['stop'] ? $s['stop'] : self::slow( $s, $did );
		if ( $next && ! $s['stop'] && ( $s['bytes'] >= $s['limit'] || $s['need'] / 2 > $s['limit'] - $s['bytes'] ) ) {
			if ( $s['hand'] || ( GuardNgin_Clock::is_night() && $s['proofs'] < self::PROOFS ) ) {
				$s['limit'] = 0;
				$s['bytes'] = 0;
			} else {
				$s['stop'] = 'limit';
			}
		}
		return $next && ! $s['stop'];
	}

	/**
	 * The state at the beginning of a night, or of a run that a person starts. What was written on the disk is one number for the day
	 * when a run by hand is before it or after it.
	 *
	 * @param array $s    State.
	 * @param bool  $hand A person started it.
	 * @return array
	 */
	private static function another( $s, $hand ) {
		$from = $s['from'] ? $s['from'] : $s['night'];
		$same = ( $hand || $s['hand'] ) && $from > time() - 20 * HOUR_IN_SECONDS;
		return array( 'night' => time(), 'limit' => 0, 'tries' => 0, 'bytes' => 0, 'proofs' => 0, 'room' => 0, 'again' => 0, 'late' => 0, 'speed' => 0, 'total' => 0, 'wrote' => $same ? $s['wrote'] : 0, 'from' => $same ? $from : time(), 'hand' => $hand ? 1 : 0, 'done' => 0, 'end' => 0, 'skim' => 0, 'stop' => '', 'nights' => self::finished( $s ) ) + $s;
	}

	/**
	 * Was so much written in the last day that another run would end at once?
	 *
	 * @return bool
	 */
	public static function had_enough() {
		$s = self::state();
		return $s['wrote'] >= self::WRITE && ( $s['from'] ? $s['from'] : $s['night'] ) > time() - 20 * HOUR_IN_SECONDS;
	}

	/** A person wants the rest now. The caller has the lock. */
	public static function by_hand() {
		$s = self::another( self::state(), true );
		update_option( self::STATE, array( 'last' => time() ) + $s, false );
	}

	/**
	 * Pictures that have all their copies already, for example made on another computer: only their numbers are noted. So
	 * thousands of them do not wait for many nights.
	 *
	 * @param array $s     State, changed here.
	 * @param float $until Time.
	 * @return bool False when the time is up. The next part goes on.
	 */
	private static function skim( &$s, $until ) {
		global $wpdb;
		do {
			$ids = array_map( 'intval', $wpdb->get_col( self::ask( 'p.ID', 'AND p.ID > %d ORDER BY p.ID LIMIT 200', array( $s['skim'] ) ) ) );
			_prime_post_caches( $ids, false, true );
			foreach ( $ids as $id ) {
				if ( self::now() >= $until ) {
					return false;
				}
				$files = GuardNgin_Pictures::files( $id );
				foreach ( $files as $file ) {
					if ( ! is_file( $file . '.webp' ) ) {
						$files = array();
					}
				}
				if ( $files ) {
					delete_post_meta( $id, GuardNgin_Pictures::OLD );
					self::count( $id );
				}
				$s['skim'] = $id;
			}
		} while ( $ids );
		$s['skim'] = -1;
		return true;
	}

	/**
	 * The nights that are over, with this one.
	 *
	 * @param array $s State.
	 * @return array Pictures and seconds of the last three.
	 */
	private static function finished( $s ) {
		$all = (array) $s['nights'];
		if ( ! empty( $s['hand'] ) ) {
			return $all; // It says nothing about what a night can do.
		}
		if ( $s['end'] ) {
			$all[] = array( $s['done'], max( 1, $s['end'] - $s['night'] ) );
		} elseif ( in_array( $s['stop'], array( 'site', 'down', 'slow', 'disk', 'killed' ), true ) ) {
			$all[] = array( 0, 0 ); // It wanted to work and could not.
		}
		return array_slice( $all, -3 );
	}

	/**
	 * For the command line.
	 *
	 * @param array $n See saved().
	 * @return array wait = pictures that wait, null = not known; nights = that it still needs, null = not known; night = the
	 *               last one: pictures, bytes of new copies, and all bytes that were written on the disk, also for proofs.
	 */
	public static function numbers( $n ) {
		$s    = self::state();
		$wait = null === $n['all'] ? null : $n['all'] - $n['done'];
		$left = self::nights( (int) $wait, $s );
		return array(
			'wait'   => $wait,
			'nights' => 0 === $wait ? 0 : ( $left ? $left : null ),
			'night'  => array( 'pictures' => $s['done'], 'copies' => $s['total'], 'written' => $s['wrote'] ),
		);
	}

	/**
	 * How many nights will it still need? Counted from what the last nights really did.
	 *
	 * @param int   $left Pictures that wait.
	 * @param array $s    State.
	 * @return int 0 = not known, because no night is over yet, or none finished a picture.
	 */
	public static function nights( $left, $s ) {
		$s   += self::state();
		$over = $s['stop'] || $s['last'] < time() - self::PAUSE || ( $s['last'] === $s['seen'] && ! GuardNgin_Clock::is_night() );
		$all  = $over ? self::finished( $s ) : (array) $s['nights'];
		$done = array_sum( array_column( $all, 0 ) );
		if ( ! $done || $left < 1 ) {
			return 0;
		}
		$time = array_column( $all, 1 );
		// So many pictures in the longest one of these nights, and fewer when it could not work in some of them.
		$one = $done / array_sum( $time ) * max( $time ) * count( array_filter( $time ) ) / count( $all );
		return max( 1, (int) ceil( round( $left / $one, 3 ) ) );
	}

	/**
	 * The first part of a night makes no copies. It proves how much space there is, because the limit of a hosting account
	 * is in no number that PHP can read. KEEP bytes of it stay free for updates, backups, orders and emails. The rest is
	 * for the copies of this night. It never writes more than the pictures that wait can need, and it ends at once when the
	 * website gets slower.
	 *
	 * @param array $s     State, changed here.
	 * @param int   $until Unix time.
	 * @return bool More to do tonight?
	 */
	private static function large( &$s, $until ) {
		if ( $s['tries'] > 1 ) {
			// The server stops PHP each time. Not again and again all night.
			$s['stop'] = 'killed';
			return false;
		}
		if ( $s['proofs'] >= self::PROOFS && ! $s['hand'] ) {
			$s['stop'] = 'limit';
			return false;
		}
		if ( $s['proofs'] ) {
			// One more only when the website is as fast as at the beginning of the night. Less than half a second says nothing.
			$feels = GuardNgin_Schedule::feels( true, $until - self::now() );
			$feels = $feels || GuardNgin_Schedule::took() <= $s['speed'] + max( 0.5, $s['speed'] / 2 ) ? $feels : 'site';
			if ( $feels ) {
				return self::late( $s, $feels );
			}
		}
		$least = self::KEEP + self::MOST / 2;
		$most  = (int) min( self::LARGE, max( $least + MB_IN_BYTES, self::KEEP + 2 * $s['each'] * self::left() ) );
		++$s['tries'];
		++$s['proofs'];
		// Counted before: PHP can be killed in the middle.
		$s['wrote'] += $most;
		self::save( $s );
		$time        = min( 40, $until - self::now() - 2 );
		$feels       = '';
		$n           = self::prove(
			$least + 1,
			$most,
			$time,
			$time,
			static function () use ( &$feels, $until ) {
				$feels = GuardNgin_Schedule::feels( true, $until - self::now() );
				return '' === $feels;
			}
		);
		$s['wrote'] += self::$wrote - $most;
		if ( 'time' === $feels ) {
			$s['tries'] = 0;
			return self::late( $s, $feels );
		}
		if ( $feels ) {
			$s['stop']  = $feels;
			$s['tries'] = 0;
			return false;
		}
		if ( null === $n ) {
			$s['tries'] = 0;
			return false;
		}
		if ( false === $n ) {
			$s['stop'] = 'space';
			$s['wait'] = time() + WEEK_IN_SECONDS;
		} elseif ( $n <= $least ) {
			$s['stop'] = 'disk';
		} else {
			$s['limit'] = $n - self::KEEP;
			$s['tries'] = 0;
		}
		return ! $s['stop'];
	}

	/**
	 * The website does not answer as usual. A little later again, but not all night.
	 *
	 * @param array  $s     State, changed here.
	 * @param string $feels See GuardNgin_Schedule::feels().
	 * @return bool More to do tonight?
	 */
	private static function late( &$s, $feels ) {
		if ( 'down' !== $feels && ++$s['late'] < self::LATE ) {
			$s['again'] = time() + GuardNgin_Schedule::REST;
			return true;
		}
		$s['stop'] = 'time' === $feels ? 'site' : $feels;
		return false;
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
	 * Was enough written for one night? How many copies there are is limited by PROOFS.
	 *
	 * @param array $s State.
	 * @return bool
	 */
	private static function enough( $s ) {
		return $s['wrote'] >= self::WRITE;
	}

	/**
	 * May this part make copies? What can be known without writing.
	 *
	 * @param array $s State.
	 * @return string limit = enough for this night, space = not enough space, folder = PHP may not write in uploads,
	 *                empty = go on.
	 */
	private static function space( $s ) {
		if ( self::enough( $s ) ) {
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
		return is_writable( $dir ) ? '' : 'folder'; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Do the numbers of the server say that space is short? Some servers give nonsense: then they say nothing. But a
	 * possible number that is very small counts on every disk.
	 *
	 * @param float|false $free Free bytes.
	 * @param float|false $all  Bytes of the disk.
	 * @return bool
	 */
	public static function short( $free, $all ) {
		return $free > 0 && ( ( $all > 2 * self::FREE && $free < self::FREE ) || ( $free <= $all && $free < self::SMALL ) );
	}

	/**
	 * Is the space of the website almost used up, so that emails and orders can stop within days? The number of the server says
	 * it on a small disk. The limit of a hosting account is in no number: there only a file can say it, and it is written only
	 * when the disk did not take a file in the last week. So the answer is also new when the hosting company gave more space.
	 *
	 * @param array $s State.
	 * @return bool
	 */
	public static function used( $s ) {
		$dir = wp_get_upload_dir()['basedir'];
		// phpcs:disable WordPress.PHP.NoSilencedErrors -- can be closed for PHP.
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( $dir ) : false;
		$all  = function_exists( 'disk_total_space' ) ? @disk_total_space( $dir ) : false;
		// phpcs:enable
		if ( $free > 0 && $free <= $all && $free < self::SMALL ) {
			return true;
		}
		if ( $s['wait'] <= time() || GuardNgin_Site::readonly() || ! is_writable( $dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return false;
		}
		return false === self::prove( 10 * MB_IN_BYTES, 10 * MB_IN_BYTES, 3, 3 );
	}

	/**
	 * Prove that there is space: a file has to become that large. It goes at once, and is never held between two parts.
	 *
	 * An account may write only 1 or 2 MB a second on many shared servers, and its visitors wait for the same disk. So
	 * the time has a limit, and it stops early when it is clear that the time is not enough.
	 *
	 * @param int   $need Bytes that are needed at least.
	 * @param int   $most Bytes that are enough. More is never written.
	 * @param float $time Seconds at most.
	 * @param float $soon Seconds after which the needed bytes are enough.
	 * @param callable|null $look Asked every two seconds: false = stop now.
	 * @return int|false|null Bytes, less than needed when the disk is too slow. False = there is not enough space. Null = this says
	 *                        nothing, because somebody took the file away: GuardNgin was switched off, for example.
	 */
	public static function prove( $need = 0, $most = self::MOST, $time = 10, $soon = 4, $look = null ) {
		$file        = wp_get_upload_dir()['basedir'] . self::TMP;
		self::$wrote = 0;
		if ( is_link( $file ) ) {
			return false;
		}
		// lane 155. Never into a file that is there: it can be a second name of another one. What a killed PHP has left goes first.
		self::release();
		$need  = min( $most, max( min( $most, self::LEAST ), $need ) );
		$part  = random_bytes( MB_IN_BYTES / 4 );
		$began = self::now();
		$asked = $began;
		$n     = 0;
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- the size is compared.
		$f  = @fopen( $file, 'xb' );
		$ok = (bool) $f;
		while ( $ok && $n < $most ) {
			$used = self::now() - $began;
			if ( $used >= $time || ( $n >= $need && $used >= $soon ) || ( $used >= 10 && $n / $used * $time < $need ) ) {
				break;
			}
			if ( $look && self::now() - $asked >= 2 ) {
				if ( ! $look() ) {
					break;
				}
				$asked = self::now();
			}
			$ok = self::$disk ? self::$disk->write( $f, $part ) : strlen( $part ) === @fwrite( $f, $part );
			$n += strlen( $part );
		}
		$ok = $ok && @fflush( $f );
		$ok = $f && @fclose( $f ) && $ok;
		// phpcs:enable
		self::$wrote = $n;
		clearstatcache( true, $file );
		if ( $ok && ! is_file( $file ) ) {
			return null;
		}
		$ok = $ok && filesize( $file ) === $n;
		self::release();
		return $ok ? $n : false;
	}

	/**
	 * Delete the file of prove(). Also called when PHP was killed before it could do that.
	 */
	public static function release() {
		$file = wp_get_upload_dir()['basedir'] . self::TMP;
		if ( is_file( $file ) || is_link( $file ) ) {
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * Whose pictures get copies: 0 = no author, and everybody who may upload. See GuardNgin_Pictures::from_staff().
	 *
	 * @return string Numbers for a list in SQL.
	 */
	private static function staff() {
		global $wpdb;
		$out = array( 0 );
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
		return (int) $wpdb->get_var( self::ask( 'p.ID', 'ORDER BY o.meta_id IS NULL, p.ID DESC LIMIT 1' ) );
	}

	/**
	 * How many pictures have no numbers yet?
	 *
	 * @return int
	 */
	private static function left() {
		global $wpdb;
		return (int) $wpdb->get_var( self::ask( 'COUNT( DISTINCT p.ID )', '' ) );
	}

	/**
	 * The question for pictures without numbers.
	 *
	 * @param string $what What to select.
	 * @param string $end  End of the question.
	 * @param array  $args Values for the end.
	 * @return string SQL.
	 */
	private static function ask( $what, $end, $args = array() ) {
		global $wpdb;
		$staff = self::staff();
		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- $staff has only numbers, the rest is written in this file.
		return $wpdb->prepare(
			"SELECT $what FROM $wpdb->posts p
			LEFT JOIN $wpdb->postmeta s ON s.post_id = p.ID AND s.meta_key = %s
			LEFT JOIN $wpdb->postmeta o ON o.post_id = p.ID AND o.meta_key = %s
			WHERE p.post_type = 'attachment' AND p.post_mime_type IN ( 'image/jpeg', 'image/png' ) AND p.post_author IN ( $staff ) AND s.meta_id IS NULL $end",
			GuardNgin_Pictures::SAVED,
			GuardNgin_Pictures::OLD,
			...$args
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
	 * @param float $most  Seconds that it may take.
	 * @return bool False when the time is up. The next part goes on.
	 */
	private static function recount( &$s, $start, $most ) {
		global $wpdb;
		do {
			$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = %s AND post_id > %d ORDER BY post_id LIMIT 50", GuardNgin_Pictures::SAVED, $s['place'] ) ) );
			_prime_post_caches( $ids, false, true );
			foreach ( $ids as $id ) {
				if ( self::now() - $start > $most ) {
					return false;
				}
				$gone = 'attachment' !== get_post_type( $id );
				if ( ! $gone && self::is_other( $id ) ) {
					// Copies that show the picture from before.
					GuardNgin_Pictures::drop_old_copies( $id, null, $is, true );
					if ( $is['wait'] ) {
						$s['place'] = $id;
						continue; // Somebody is writing it at this moment.
					}
					$gone = ! $is['all'];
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
			$note = wp_basename( $file );
			if ( isset( $made[ $note ] ) && ! isset( $made[ $note ][3] ) && ! file_exists( $file . '.webp' ) ) {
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
