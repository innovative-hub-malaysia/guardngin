<?php
/**
 * Can the newest backup be opened? The list of UpdraftPlus and the size of its files say nothing about what is in them.
 *
 * Only reads, a piece in each request, and never more than some megabytes at once: a zip is opened at its end, where the list of its
 * files is, that list is read to its end, and a few files out of it are unpacked and compared with their sum. The database is unpacked
 * from start to end, because its last line is the only proof that it is whole.
 *
 * The older backups are looked at too, once: is the list of files at the end of each zip there, and the last line of the database? A
 * backup that was made while the disk was full does not have them, and UpdraftPlus lists it like a good one. What is found here decides
 * whether GuardNgin_Check_Backup calls a backup complete.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Backup_Look
 */
class GuardNgin_Backup_Look {

	/** So many files are unpacked out of each zip: the first, the last, and some between them. */
	const PICKS = 5;

	/** A larger file in a zip is not unpacked, only its start is looked at. */
	const LARGE = 20 * MB_IN_BYTES;

	/** Read so much at once. Packed text can become a thousand times larger, so a piece to unpack is small. */
	const PIECE  = 262144;
	const PACKED = 8192;

	/** Much smaller than the backup before: less than half of it, and at least so much is gone. */
	const LOST = 2 * MB_IN_BYTES;

	/** Tables without which WordPress has nothing to show. */
	const TABLES = array( 'options', 'posts', 'postmeta', 'users', 'usermeta', 'terms' );

	/** What a part of a backup is for a person. */
	const NAMES = array( 'plugins' => 'plugins', 'themes' => 'themes', 'uploads' => 'images and other uploads', 'others' => 'other files', 'mu-plugins' => 'must-use plugins', 'wpcore' => 'WordPress itself', 'more' => 'more files', 'db' => 'database' );

	/** Option: what the last complete look at a backup said: time (of the backup), at (of the look), items. */
	const STATE = 'guardngin_backup_look';

	/** In a round by itself the same backup is opened again after so many days, a new one always. */
	const DAYS = 6;

	// lane backup.
	/** Option: what is known about each file of the backups in the list: name => size, time, what is wrong (empty = nothing). */
	const FILES = 'guardngin_backup_files';

	/** Seconds for the older backups in one round. The next night goes on. */
	const NIGHT = 30;

	/** What is no damage: not here, locked with a password, too large for one request, of an unknown kind. */
	const OTHER = array( 'far', 'locked', 'long', 'other' );
	// end of lane backup.

	/**
	 * The step.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function run( $job ) {
		$last = GuardNgin_Check_Backup::last_complete();
		$seen = get_option( self::STATE );
		if ( $last && ! $job->data && GuardNgin_Runner::$timed && is_array( $seen ) && $seen['time'] === $last && $seen['at'] > time() - self::DAYS * DAY_IN_SECONDS ) {
			$items = $seen['items'];
		} else {
			$items = self::open( $job );
			if ( null === $items ) {
				return null;
			}
			if ( $items && ! GuardNgin_Runner::readonly() ) {
				update_option( self::STATE, array( 'time' => $last, 'at' => time(), 'items' => $items ), false );
			}
		}
		// lane whole: nobody knows yet whether files are missing in it. The step before can also end before it has begun with that.
		$sets = GuardNgin_Check_Backup::sets();
		$half = GuardNgin_Backup_Names::is_at( $last ) || ! empty( $sets[ $last ]['names']['open'] );
		foreach ( $items as $n => $i ) {
			if ( 'backup-opens' === $i['id'] ) {
				( $half && 'ask' !== $i['status'] ) || GuardNgin_Backup_New::opened( $last, 'ask' !== $i['status'] );
				$items[ $n ] = 'ask' === $i['status'] ? GuardNgin_Backup_New::judge( $i ) : $i;
			}
		}
		return $items;
	}

	// lane backup: known(), remember(), all(), look().
	/**
	 * What is wrong with this file of a backup, as far as GuardNgin has opened it?
	 *
	 * @param string $file Path.
	 * @param int    $size Its size now.
	 * @return string|null Empty = it was good. Null = nobody has looked at it as it is now.
	 */
	public static function known( $file, $size ) {
		$all = get_option( self::FILES );
		$is  = isset( $all[ basename( $file ) ] ) ? $all[ basename( $file ) ] : null;
		return $is && $is[0] === $size && GuardNgin_Sight::ask( 'filemtime', $file ) === $is[1] ? $is[2] : null;
	}

	/**
	 * Keep it. Files that are not in the list of UpdraftPlus any more are forgotten.
	 *
	 * @param array $new Path => what is wrong.
	 */
	private static function remember( $new ) {
		if ( ! $new || GuardNgin_Runner::readonly() ) {
			return;
		}
		$all = get_option( self::FILES );
		$all = is_array( $all ) ? $all : array();
		foreach ( $new as $file => $why ) {
			$all[ basename( $file ) ] = array( (int) GuardNgin_Sight::ask( 'filesize', $file ), GuardNgin_Sight::ask( 'filemtime', $file ), $why );
		}
		$names = array();
		foreach ( (array) get_option( 'updraft_backup_history', array() ) as $b ) {
			$names += array_flip( array_column( self::files( (array) $b ), 1 ) );
		}
		update_option( self::FILES, array_intersect_key( $all, $names ), false );
	}

	/**
	 * The step: open every file of all backups that was not opened yet, the newest backup first.
	 *
	 * @param GuardNgin_Job $job Place, in data: spent (seconds), file, at, alone.
	 * @return array|null No items: GuardNgin_Check_Backup::run() says what was found.
	 */
	public static function all( $job ) {
		$start = microtime( true );
		if ( GuardNgin_Runner::readonly() || GuardNgin_Backup_New::is_running() || ! self::can() ) {
			return array();
		}
		$job->data += array( 'spent' => 0, 'file' => '', 'at' => array(), 'list' => 1 );
		$list       = (array) get_option( 'updraft_backup_history', array() );
		krsort( $list );
		$new  = array();
		$stop = false;
		foreach ( $list as $b ) {
			foreach ( is_array( $b ) ? self::files( $b ) : array() as $one ) {
				$file = GuardNgin_Tools::updraft_dir() . '/' . $one[1];
				if ( $stop || ! GuardNgin_Sight::is_file( $file ) || isset( $new[ $file ] ) || null !== self::known( $file, (int) GuardNgin_Sight::ask( 'filesize', $file ) ) ) {
					continue;
				}
				if ( $job->data['file'] !== $one[1] ) {
					$job->data = array( 'file' => $one[1], 'at' => array(), 'alone' => 0 ) + $job->data;
				}
				$why = self::look( $one[0], $file, $job );
				if ( 'long' === $why && ! $job->data['alone'] && $new ) {
					$job->data['alone'] = 1; // Once more, with the whole time of a request.
					$why                = null;
				}
				if ( null !== $why ) {
					$new[ $file ] = in_array( $why, self::OTHER, true ) ? '' : $why;
				}
				$stop = null === $why || ! GuardNgin_Job::more();
			}
		}
		self::remember( $new );
		$job->data['spent'] += microtime( true ) - $start;
		return $stop && $job->data['spent'] < self::NIGHT ? null : array();
	}

	/**
	 * Are the functions of PHP there that open a backup?
	 *
	 * @return bool
	 */
	private static function can() {
		return GuardNgin_Sight::can( 'fopen', 'fseek', 'fread', 'filesize', 'filemtime', 'gzopen', 'gzread', 'gzeof', 'gzclose', 'inflate_init', 'inflate_add' );
	}

	/**
	 * Open one file.
	 *
	 * @param string        $part Part of the backup.
	 * @param string        $file Path.
	 * @param GuardNgin_Job $job  Place.
	 * @return string|null Empty = whole, one of OTHER, or what is wrong. Null = go on in the next request.
	 */
	private static function look( $part, $file, $job ) {
		if ( ! GuardNgin_Sight::is_file( $file ) ) {
			return 'far';
		}
		if ( preg_match( '~\.crypt$~i', $file ) ) {
			return 'locked';
		}
		if ( preg_match( '~\.zip$~i', $file ) ) {
			return self::zip( $file, $job );
		}
		return 0 === strpos( $part, 'db' ) ? self::database( $file, $job, 'db' === $part && empty( $job->data['list'] ) ) : 'other';
	}
	// end of lane backup.

	/**
	 * Open the newest complete backup.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null Items.
	 */
	private static function open( $job ) {
		$t    = 'GuardNgin_Tools';
		$sets = GuardNgin_Check_Backup::sets();
		$good = array_keys( array_filter( wp_list_pluck( $sets, 'complete' ) ) );
		if ( ! $good || array_filter( wp_list_pluck( $sets, 'dark' ) ) || ! self::can() ) {
			return array(); // backup-complete says that there is none. The runner says what could not be read.
		}
		$time = max( $good );
		$list = (array) get_option( 'updraft_backup_history', array() );
		if ( ! $job->data || $job->data['time'] !== $time ) {
			// Also when UpdraftPlus made a new one, or deleted this one, between two requests.
			$job->data = array( 'time' => $time, 'n' => 0, 'at' => array(), 'bad' => array(), 'far' => 0, 'locked' => 0, 'long' => 0, 'other' => 0, 'whole' => 0, 'tables' => 0 );
		}
		$files = self::files( $list[ $time ] );
		while ( $job->data['n'] < count( $files ) ) {
			list( $part, $name ) = $files[ $job->data['n'] ];
			$file                = $t::updraft_dir() . '/' . $name;
			$why                 = self::look( $part, $file, $job );
			if ( null === $why ) {
				return null;
			}
			if ( 'long' === $why && empty( $job->data['alone'] ) ) {
				// Once more, with the whole time of a request.
				$job->data['alone'] = 1;
				return null;
			}
			if ( in_array( $why, self::OTHER, true ) ) {
				++$job->data[ $why ];
			} else {
				self::remember( array( $file => $why ) ); // lane backup.
				if ( '' === $why ) {
					++$job->data['whole'];
				} else {
					$job->data['bad'][] = self::name( $part ) . ': ' . $why;
				}
			}
			unset( $job->data['alone'] );
			$job->data['at'] = array();
			++$job->data['n'];
			if ( ! GuardNgin_Job::more() && $job->data['n'] < count( $files ) ) {
				return null;
			}
		}
		return array_merge( self::say( $job->data, count( $files ) ), self::smaller( $time, $good, $list ) );
	}

	/**
	 * What a person reads.
	 *
	 * @param array $d Findings.
	 * @param int   $n Number of files.
	 * @return array Items.
	 */
	private static function say( $d, $n ) {
		$t    = 'GuardNgin_Tools';
		$day  = 'Backup of ' . wp_date( 'Y-m-d H:i', $d['time'] ) . '. ';
		$base = $d['tables'] ? 'The database has ' . $d['tables'] . ' tables and is complete to its last line. ' : '';
		if ( $d['bad'] ) {
			return array( $t::item( 'backup-opens', 'ask', 'Damaged files in the newest backup: ' . count( $d['bad'] ), $day . $t::join( $d['bad'], 5 ) . '. The website cannot be brought back with it. Delete no older backup until there is a new one that is good.' ) );
		}
		$left = array();
		if ( $d['far'] ) {
			$left[] = 'Not on this server: ' . $d['far'] . ' of ' . $n . ' files, they are in the storage that is set in UpdraftPlus. A person can download them there and open them.';
		}
		if ( $d['locked'] ) {
			$left[] = 'The database is locked with a password. Only UpdraftPlus can open it, so keep the password in a safe place outside this website.';
		}
		if ( $d['long'] ) {
			$left[] = 'The database is so large that it could not be read to its end in the time of one request.';
		}
		if ( $d['other'] ) {
			$left[] = 'Files that GuardNgin cannot open: ' . $d['other'] . '.';
		}
		$whole = $d['whole'] ? 'Opened: ' . $d['whole'] . ' of ' . $n . ' files. ' : '';
		if ( $left ) {
			// The next time is the same: nobody can look at it from here.
			return array( $t::item( 'backup-opens', 'info', $d['whole'] ? 'A part of the newest backup could not be opened here' : 'The newest backup could not be opened here', $day . $whole . $base . implode( ' ', $left ) ) + array( 'unknown' => 'never' ) );
		}
		return array( $t::item( 'backup-opens', 'ok', 'The newest complete backup can be opened', $day . $whole . $base . 'GuardNgin reads the list of files in every part and a few of the files, not all of them.' ) );
	}

	/**
	 * Is a part suddenly much smaller than in the complete backup before?
	 *
	 * @param int   $time Newest complete backup.
	 * @param array $good Times of all complete ones.
	 * @param array $list List of UpdraftPlus.
	 * @return array Items.
	 */
	private static function smaller( $time, $good, $list ) {
		$t      = 'GuardNgin_Tools';
		$before = array_diff( $good, array( $time ) );
		if ( ! $before ) {
			return array();
		}
		$before = max( $before );
		$old    = self::sizes( $list[ $before ] );
		$less   = array();
		foreach ( self::sizes( $list[ $time ] ) as $part => $size ) {
			if ( $size && isset( $old[ $part ] ) && $size < $old[ $part ] / 2 && $old[ $part ] - $size > self::LOST ) {
				$less[] = self::name( $part ) . ' ' . $t::mb( $size ) . ', before ' . $t::mb( $old[ $part ] );
			}
		}
		if ( ! $less ) {
			return array();
		}
		return array( $t::item( 'backup-smaller', 'ask', 'The newest backup is much smaller than the one before', $t::join( $less ) . '. The one before is from ' . wp_date( 'Y-m-d', $before ) . '. Did somebody clean up or delete much since then? Then all is well, and this point goes with the next backup. If nobody did, something is missing on the website or in the backup: keep the older backup and find out what.' ) );
	}

	/**
	 * Size of each part, all its files together.
	 *
	 * @param array $b Entry of UpdraftPlus.
	 * @return array Part => bytes, 0 = nobody knows.
	 */
	private static function sizes( $b ) {
		$out = array();
		foreach ( self::NAMES as $part => $name ) {
			$sum = 0;
			foreach ( isset( $b[ $part ] ) ? array_values( (array) $b[ $part ] ) : array() as $n => $file ) {
				$key  = $part . ( $n ? $n : '' ) . '-size';
				$size = isset( $b[ $key ] ) ? (int) $b[ $key ] : 0;
				$sum  = $size && null !== $sum ? $sum + $size : null;
			}
			$out[ $part ] = (int) $sum;
		}
		return $out;
	}

	/**
	 * The files of a backup. Those that the paid version adds later stand in the same lists.
	 *
	 * @param array $b Entry of UpdraftPlus.
	 * @return array Each one part, name.
	 */
	public static function files( $b ) {
		$out = array();
		foreach ( $b as $part => $names ) {
			if ( ! preg_match( '~^(?:db\d*|' . implode( '|', array_diff( array_keys( self::NAMES ), array( 'db' ) ) ) . ')$~D', $part ) ) {
				continue;
			}
			foreach ( (array) $names as $name ) {
				$out[] = array( $part, basename( (string) $name ) );
			}
		}
		return $out;
	}

	/**
	 * A part in words.
	 *
	 * @param string $part Part.
	 * @return string
	 */
	private static function name( $part ) {
		return isset( self::NAMES[ $part ] ) ? self::NAMES[ $part ] : 'another database';
	}

	/**
	 * Is this zip whole?
	 *
	 * @param string        $file Path.
	 * @param GuardNgin_Job $job  Place, in at: n, from, end, pos, k, picks.
	 * @return string|null Empty = yes. Null = go on in the next request.
	 */
	private static function zip( $file, $job ) {
		$h = @fopen( $file, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( ! $h ) {
			GuardNgin_Sight::closed( $file );
			return 'other';
		}
		$at = $job->data['at'];
		if ( ! $at ) {
			$at = self::end_of_zip( $h, (int) filesize( $file ) );
			if ( is_string( $at ) ) {
				return $at;
			}
			$at['pick'] = empty( $job->data['list'] ) ? $at['pick'] : array(); // lane backup: only the list of its files.
		}
		$why             = $at['k'] < $at['n'] ? self::names_in_zip( $h, $at ) : '';
		$why             = '' === $why ? self::files_in_zip( $h, $at ) : $why;
		$job->data['at'] = $at;
		return $why;
	}

	/**
	 * The last bytes of a zip say where the list of its files is. A zip that was cut off does not have them.
	 *
	 * @param resource $h    File.
	 * @param int      $size Its size.
	 * @return array|string Place at the start of the list, or what is wrong.
	 */
	private static function end_of_zip( $h, $size ) {
		$from = max( 0, $size - 65557 - 20 );
		$tail = self::read( $h, $from, $size - $from );
		$p    = strrpos( $tail, "PK\x05\x06" );
		$e    = false !== $p && strlen( $tail ) >= $p + 22 ? unpack( 'vdisk/vfirst/vhere/vn/Vlen/Vfrom/vnote', substr( $tail, $p + 4, 18 ) ) : null;
		if ( ! $e || $from + $p + 22 + $e['note'] > $size ) {
			return 'the end of the file is missing';
		}
		$end = $from + $p;
		$two = $p >= 20 && "PK\x06\x07" === substr( $tail, $p - 20, 4 );
		if ( $two || 0xFFFF === $e['n'] || 0xFFFFFFFF === $e['len'] || 0xFFFFFFFF === $e['from'] ) {
			// A large zip has the real numbers in another place. Some programs write that place for a small one too.
			$two = $two ? unpack( 'Vdisk/Pat', substr( $tail, $p - 16, 12 ) ) : null;
			$big = $two ? self::read( $h, $two['at'], 56 ) : '';
			if ( 56 !== strlen( $big ) || "PK\x06\x06" !== substr( $big, 0, 4 ) ) {
				return 'the list of its files is damaged';
			}
			$e   = unpack( 'Pn/Plen/Pfrom', substr( $big, 32, 24 ) );
			$end = $two['at'];
		}
		if ( ! $e['n'] ) {
			return 'the file is empty';
		}
		if ( $e['from'] + $e['len'] !== $end ) {
			return 'a part of the file is missing';
		}
		$picks = array();
		for ( $i = 0; $i < self::PICKS; $i++ ) {
			$picks[ (int) floor( $i * ( $e['n'] - 1 ) / ( self::PICKS - 1 ) ) ] = 1;
		}
		return array( 'n' => $e['n'], 'end' => $end, 'pos' => $e['from'], 'k' => 0, 'pick' => $picks, 'look' => array() );
	}

	/**
	 * Read the list of the files in a zip.
	 *
	 * @param resource $h  File.
	 * @param array    $at Place, changed.
	 * @return string|null
	 */
	private static function names_in_zip( $h, &$at ) {
		while ( $at['k'] < $at['n'] ) {
			$text = self::read( $h, $at['pos'], min( self::PIECE, $at['end'] - $at['pos'] ) );
			$p    = 0;
			while ( $at['k'] < $at['n'] && strlen( $text ) >= $p + 46 && "PK\x01\x02" === substr( $text, $p, 4 ) ) {
				$e    = unpack( 'vflags/vhow/vtime/vday/Vsum/Vpacked/Vsize/vname/vextra/vnote/vdisk/vkind/Vrights/Vfrom', substr( $text, $p + 8, 38 ) );
				$next = $p + 46 + $e['name'] + $e['extra'] + $e['note'];
				if ( strlen( $text ) < $next ) {
					break;
				}
				if ( isset( $at['pick'][ $at['k'] ] ) ) {
					$at['look'][] = self::large( $e, substr( $text, $p + 46 + $e['name'], $e['extra'] ) );
				}
				$p = $next;
				++$at['k'];
			}
			$at['pos'] += $p;
			if ( ! $p ) {
				return 'the list of its files is damaged';
			}
			if ( ! GuardNgin_Job::more() && $at['k'] < $at['n'] ) {
				return null;
			}
		}
		return $at['pos'] === $at['end'] ? '' : 'the list of its files is damaged';
	}

	/**
	 * lane whole: all names in a zip, out of the list at its end. It reads the list only, a piece at a time.
	 *
	 * @param string   $file  Path.
	 * @param callable $each  Gets a name as it stands in the zip.
	 * @param float    $until Time as microtime( true ) says it.
	 * @return bool|null False = the list cannot be read. Null = the time was up.
	 */
	public static function each_name( $file, $each, $until ) {
		$h = @fopen( $file, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( ! $h ) {
			return false;
		}
		$at = self::end_of_zip( $h, (int) filesize( $file ) );
		$ok = is_array( $at );
		for ( $k = 0; $ok && $k < $at['n']; ) {
			if ( microtime( true ) > $until ) {
				$ok = null;
				break;
			}
			$text = self::read( $h, $at['pos'], min( self::PIECE, $at['end'] - $at['pos'] ) );
			$p    = 0;
			$len  = strlen( $text );
			while ( $k < $at['n'] && $len >= $p + 46 && "PK\x01\x02" === substr( $text, $p, 4 ) ) {
				$e    = unpack( 'vname/vextra/vnote', substr( $text, $p + 28, 6 ) );
				$next = $p + 46 + $e['name'] + $e['extra'] + $e['note'];
				if ( $len < $next ) {
					break;
				}
				$each( substr( $text, $p + 46, $e['name'] ) );
				$p = $next;
				++$k;
			}
			$at['pos'] += $p;
			$ok         = $p > 0;
		}
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $ok;
	}

	/**
	 * Numbers above 4 GB are not in their usual place.
	 *
	 * @param array  $e     Entry.
	 * @param string $extra Its extra part.
	 * @return array flags, how, sum, packed, size, name, from.
	 */
	private static function large( $e, $extra ) {
		for ( $p = 0; $p + 4 <= strlen( $extra ); $p += 4 + $is['len'] ) {
			$is = unpack( 'vid/vlen', substr( $extra, $p, 4 ) );
			if ( 1 === $is['id'] ) {
				$p += 4;
				foreach ( array( 'size', 'packed', 'from' ) as $key ) {
					if ( 0xFFFFFFFF === $e[ $key ] && strlen( $extra ) >= $p + 8 ) {
						$e[ $key ] = unpack( 'P', substr( $extra, $p, 8 ) )[1];
						$p        += 8;
					}
				}
				break;
			}
		}
		return array_intersect_key( $e, array_flip( array( 'flags', 'how', 'sum', 'packed', 'size', 'from' ) ) );
	}

	/**
	 * Unpack a few files, and compare each one with its sum.
	 *
	 * @param resource $h  File.
	 * @param array    $at Place, changed.
	 * @return string|null
	 */
	private static function files_in_zip( $h, &$at ) {
		while ( $at['look'] ) {
			$e    = $at['look'][0];
			$head = self::read( $h, $e['from'], 30 );
			if ( 30 !== strlen( $head ) || "PK\x03\x04" !== substr( $head, 0, 4 ) ) {
				return 'files in it are damaged';
			}
			$is   = unpack( 'vname/vextra', substr( $head, 26, 4 ) );
			$from = $e['from'] + 30 + $is['name'] + $is['extra'];
			// 1 = with a password. 0 = not packed, 8 = the usual way.
			if ( $e['size'] <= self::LARGE && $e['packed'] <= self::LARGE && ! ( $e['flags'] & 1 ) && in_array( $e['how'], array( 0, 8 ), true ) && ! self::fits( $h, $from, $e ) ) {
				return 'files in it are damaged';
			}
			array_shift( $at['look'] );
			if ( ! GuardNgin_Job::more() && $at['look'] ) {
				return null;
			}
		}
		return '';
	}

	/**
	 * Does one file in a zip have the size and the sum that the list says?
	 *
	 * @param resource $h    File.
	 * @param int      $from Where its content starts.
	 * @param array    $e    See large().
	 * @return bool
	 */
	private static function fits( $h, $from, $e ) {
		$sum  = hash_init( 'crc32b' );
		$zip  = 8 === $e['how'] ? inflate_init( ZLIB_ENCODING_RAW ) : null;
		$size = 0;
		for ( $left = $e['packed']; $left > 0; $left -= self::PACKED ) {
			$text = self::read( $h, $from, min( self::PACKED, $left ) );
			$from += self::PACKED;
			if ( strlen( $text ) !== min( self::PACKED, $left ) ) {
				return false;
			}
			$text = $zip ? @inflate_add( $zip, $text ) : $text; // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( false === $text ) {
				return false;
			}
			$size += strlen( $text );
			if ( $size > $e['size'] ) {
				return false;
			}
			hash_update( $sum, $text );
		}
		return $size === $e['size'] && sprintf( '%08x', $e['sum'] ) === hash_final( $sum );
	}

	/**
	 * Is the database whole? UpdraftPlus writes its own last lines when everything before them is done.
	 *
	 * @param string        $file Path.
	 * @param GuardNgin_Job $job  Gets the number of tables.
	 * @param bool          $main The database of this website, and not another one that the paid version saves too.
	 * @return string|null long = the time of this request is not enough.
	 */
	private static function database( $file, $job, $main ) {
		global $wpdb;
		$h = @gzopen( $file, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $h ) {
			GuardNgin_Sight::closed( $file );
			return 'other';
		}
		$made = array();
		$rows = array();
		$last = '';
		while ( ! gzeof( $h ) ) {
			$text = @gzread( $h, self::PIECE ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( ! is_string( $text ) || '' === $text ) {
				break;
			}
			$text = $last . $text;
			self::tables( $text, "\nCREATE TABLE ", $made );
			self::tables( $text, "\nINSERT INTO ", $rows );
			$last = substr( $text, -300 );
			if ( ! GuardNgin_Job::more() && ! gzeof( $h ) ) {
				gzclose( $h );
				return 'long';
			}
		}
		gzclose( $h );
		if ( ! preg_match( '~/\*!40101 SET \w+\s*=\s*@OLD_\w+ \*/;\s*$~D', $last ) ) {
			return 'its end is missing';
		}
		if ( ! $main ) {
			return '';
		}
		$job->data['tables'] = count( $made );
		$gone                = array();
		foreach ( self::TABLES as $name ) {
			$table = $wpdb->prefix . $name;
			if ( isset( $wpdb->$name ) && $wpdb->$name !== $table ) {
				continue; // The users of another website, or of the network.
			}
			if ( ! isset( $made[ $table ] ) || ( 'options' === $name && ! isset( $rows[ $table ] ) ) ) {
				$gone[] = $name;
			}
		}
		return $gone ? 'without the main tables ' . implode( ', ', $gone ) : '';
	}

	/**
	 * Names of the tables behind a word at the start of a line.
	 *
	 * @param string $text Piece of the database.
	 * @param string $word The word.
	 * @param array  $all  Name => 1, more are added.
	 */
	private static function tables( $text, $word, &$all ) {
		$p = -1;
		while ( false !== ( $p = strpos( $text, $word, $p + 1 ) ) ) { // phpcs:ignore Generic.CodeAnalysis, Squiz.PHP.DisallowMultipleAssignments
			if ( preg_match( '~\G(?:IF NOT EXISTS )?`([^`\n]+)`~', $text, $m, 0, $p + strlen( $word ) ) ) {
				$all[ $m[1] ] = 1;
			}
		}
	}

	/**
	 * Read a piece of a file.
	 *
	 * @param resource $h    File.
	 * @param int      $from Place.
	 * @param int      $len  Bytes.
	 * @return string Shorter at the end of the file.
	 */
	private static function read( $h, $from, $len ) {
		$text = '';
		if ( $len < 1 || $from < 0 || -1 === fseek( $h, $from ) ) {
			return '';
		}
		while ( strlen( $text ) < $len ) {
			$is = fread( $h, $len - strlen( $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( ! is_string( $is ) || '' === $is ) {
				break;
			}
			$text .= $is;
		}
		return $text;
	}
}
