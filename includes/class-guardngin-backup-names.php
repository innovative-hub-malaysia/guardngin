<?php
/**
 * lane whole. Is every file of the website in the backup?
 *
 * On a slow server two runs of UpdraftPlus can write at the same time. Then one zip is there twice, another one never came, and UpdraftPlus
 * says that the backup is complete: all its files are there, each can be opened, and each has the right size. Only the names show it.
 *
 * So the names at the end of each zip are compared with the files on the disk, once for each backup, the newest one first. It only reads, and
 * never the content of a zip. Of each name 8 bytes of a sum are kept in the memory while it works: 200,000 names need about 3 MB.
 *
 * A file counts as missing when it was there before the backup began, has not been touched since, can be read, and UpdraftPlus does not leave
 * it out. FILES and BYTES are the border: UpdraftPlus loses whole portions, and a portion has up to 500 files or 25 MB, and the smallest zip
 * has 25 MB. Single files are missing for harmless reasons, such as a file that was being written at that moment.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-goes-set.php';
require_once __DIR__ . '/class-guardngin-backup-look.php';

/**
 * Class GuardNgin_Backup_Names
 */
class GuardNgin_Backup_Names {

	/** So long an update that closes a known hole waits for the result, when the round of the night was broken off. */
	const SOON = 6 * HOUR_IN_SECONDS;

	/** Option: sets (time of a backup => result), work (place in the one that is compared now), night (when a round was through with this step). */
	const STATE = 'guardngin_backup_names';

	/** From so many missing files on, or so many bytes, a part of a backup is not complete. */
	const FILES = 20;
	const BYTES = 25 * MB_IN_BYTES;

	/** Seconds in one round for the newest backup, and for an older one. The next round goes on. */
	const TIME = 240;
	const OLD  = 30;

	/** Seconds for one backup in all rounds together. Then nobody tries it again. */
	const MOST = 1200;

	/** Seconds for the names of all zips of one part. They are read again in each request. Longer than this = it cannot be compared here. */
	const BUILD = 7;

	/** So much of the log of a backup is read. A large one has less than 2 MB. */
	const LOG = 20 * MB_IN_BYTES;

	/** PHP was killed so often in the same place: it cannot be compared here. */
	const TRIES = 3;

	/** So long what deletes or updates waits for the result. After that the backup counts as it did before. */
	const WAIT = 3 * DAY_IN_SECONDS;

	/** A file must be so much older than the backup. The clock of the disk can be another one than that of PHP. */
	const SURE = HOUR_IN_SECONDS;

	/** Part => its folder. What lies in the others belongs to many places, and the database is looked at elsewhere. */
	const PARTS = array( 'uploads', 'plugins', 'themes' );

	/** For tests: nobody can give a file an older time of its last change. Seconds, or a function that gets the path. @var int|callable */
	public static $older = 0;

	/** For tests: as WAIT. @var int */
	public static $wait = self::WAIT;

	// ---------------------------------------------------------------- What is known.

	/**
	 * What is known about all backups.
	 *
	 * @return array sets, work.
	 */
	private static function state() {
		$s = get_option( self::STATE );
		return ( is_array( $s ) ? $s : array() ) + array( 'sets' => array(), 'work' => array(), 'night' => 0 );
	}

	/**
	 * The zips of the parts that can be compared: all of them are on this server.
	 *
	 * @param array $b Entry of UpdraftPlus.
	 * @return array Part => paths.
	 */
	private static function zips( $b ) {
		$out = array();
		foreach ( self::PARTS as $part ) {
			$all = array();
			foreach ( isset( $b[ $part ] ) ? (array) $b[ $part ] : array() as $name ) {
				$file = GuardNgin_Tools::updraft_dir() . '/' . basename( (string) $name );
				if ( ! preg_match( '~\.zip$~iD', $file ) || ! GuardNgin_Sight::is_file( $file ) ) {
					continue 2;
				}
				$all[] = $file;
			}
			if ( $all ) {
				$out[ $part ] = $all;
			}
		}
		return $out;
	}

	/**
	 * A backup is the same one as long as UpdraftPlus lists the same files with the same sizes.
	 *
	 * @param array $b Entry of UpdraftPlus.
	 * @return string
	 */
	private static function id( $b ) {
		$all = array();
		foreach ( $b as $key => $is ) {
			if ( preg_match( '~^(?:' . implode( '|', self::PARTS ) . ')(?:\d*-size)?$~D', (string) $key ) ) {
				$all[ $key ] = $is;
			}
		}
		ksort( $all );
		return md5( (string) wp_json_encode( $all ) );
	}

	/**
	 * What the comparison said.
	 *
	 * @param int   $time Time of the backup.
	 * @param array $b    Entry of UpdraftPlus.
	 * @return array seen = was it compared, lost = part => array( files, bytes, folder with most of them, zips that are there twice, did two
	 *               runs work at the same time ) above the border, few = files below it, dark = why it could not be compared (empty = it was),
	 *               open = the result is still to come.
	 */
	public static function of( $time, $b ) {
		$sets = self::state()['sets'];
		$is   = isset( $sets[ $time ] ) && self::id( $b ) === $sets[ $time ]['id'] ? $sets[ $time ] : null;
		$out  = array( 'seen' => (bool) $is, 'lost' => array(), 'few' => 0, 'dark' => $is ? $is['dark'] : '', 'open' => false );
		foreach ( $is ? $is['parts'] : array() as $part => $p ) {
			if ( $p['n'] >= self::FILES || $p['bytes'] >= self::BYTES ) {
				$out['lost'][ $part ] = array( $p['n'], $p['bytes'], $p['where'], $p['twins'], ! empty( $p['runs'] ) );
			} else {
				$out['few'] += $p['n'];
				$out['dark'] = '' === $out['dark'] && $p['late'] >= self::FILES ? 'late' : $out['dark'];
			}
		}
		$out['open'] = ! $is && $time > time() - self::$wait && self::can() && self::zips( $b );
		return $out;
	}

	/**
	 * Is this backup compared at the moment? It goes on in the next round.
	 *
	 * @param int $time Time of a backup.
	 * @return bool
	 */
	public static function is_at( $time ) {
		$work = self::state()['work'];
		return isset( $work['time'] ) && $work['time'] === (int) $time;
	}

	/**
	 * A round is through with the step. What is not compared now had its night.
	 */
	public static function night() {
		if ( GuardNgin_Runner::$timed && ! GuardNgin_Site::readonly() && ! GuardNgin_Backup_New::is_running() ) {
			update_option( self::STATE, array( 'night' => time() ) + self::state(), false );
		}
	}

	/**
	 * Is it too early to take this backup without its result? For what cannot wait for days, such as a known hole.
	 *
	 * @param int   $time Time of a backup.
	 * @param array $is   See of().
	 * @return bool
	 */
	public static function is_early( $time, $is ) {
		return $is['open'] && self::state()['night'] < $time && $time > time() - self::SOON;
	}

	/**
	 * For the reason why a backup is not complete.
	 *
	 * @param array $lost See of().
	 * @return string[] Such as "uploads without 1,012 files".
	 */
	public static function why( $lost ) {
		$out = array();
		foreach ( $lost as $part => $p ) {
			$out[] = $part . ' without ' . number_format_i18n( $p[0] ) . ( 1 === $p[0] ? ' file' : ' files' );
		}
		return $out;
	}

	/**
	 * The same in sentences.
	 *
	 * @param array $lost See of().
	 * @return string
	 */
	public static function words( $lost ) {
		$out   = array();
		$twins = 0;
		foreach ( $lost as $part => $p ) {
			$out[]  = $part . ': ' . number_format_i18n( $p[0] ) . ' files, ' . GuardNgin_Tools::mb( $p[1] ) . ( '' === $p[2] ? '' : ', many of them in ' . $part . '/' . $p[2] );
			$twins += $p[3];
		}
		return 'GuardNgin compared the names in the backup with the files of the website. These are older than the backup and are not in it: ' . implode( '; ', $out ) . '.' . ( $twins ? ' A zip file with the same names as another one: ' . $twins . '.' : '' ) . ( self::crossed( $lost ) ? ' Two runs of UpdraftPlus wrote at the same time.' : '' );
	}

	/**
	 * Did two runs of UpdraftPlus write at the same time? Their zips do not always show it: one can be there twice, others are not in the list of
	 * UpdraftPlus, or there is only a gap.
	 *
	 * @param array $lost See of().
	 * @return bool
	 */
	public static function crossed( $lost ) {
		return array_sum( array_column( $lost, 3 ) ) > 0 || in_array( true, array_column( $lost, 4 ), true );
	}

	/**
	 * The same in the log that UpdraftPlus keeps of each backup. Each line has the number of its run. A line of an older run after a newer one
	 * has begun to work: both were alive. A run that sees the other one and stops never says that it begins.
	 *
	 * @param string $file A zip of the backup.
	 * @return bool False = no, or there is no log any more.
	 */
	private static function runs( $file ) {
		$log = preg_match( '~_([0-9a-f]{12})-[a-z-]+\d*\.zip$~D', $file, $m ) ? dirname( $file ) . '/log.' . $m[1] . '.txt' : '';
		if ( '' === $log || ! GuardNgin_Sight::is_file( $log ) || ! GuardNgin_Sight::can( 'fgets' ) ) {
			return false;
		}
		$h    = @fopen( $log, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- read only.
		$top  = -1;
		$yes  = false;
		$read = 0;
		while ( $h && ! $yes && $read < self::LOG ) {
			$line = fgets( $h, 8192 );
			if ( false === $line ) {
				break;
			}
			$read += strlen( $line );
			if ( preg_match( '~^\d+\.\d+ \((\d+)\) (Backup run: resumption=)?~', $line, $m ) ) {
				$yes = (int) $m[1] < $top;
				$top = isset( $m[2] ) ? max( $top, (int) $m[1] ) : $top;
			}
		}
		$h && fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- see above.
		return $yes;
	}

	/**
	 * What the point about the newest complete backup says about it.
	 *
	 * @param array $is See of().
	 * @return string Empty = nothing.
	 */
	public static function note( $is ) {
		if ( ! $is['seen'] ) {
			return $is['open'] ? ' GuardNgin still compares its files with the website.' : '';
		}
		if ( '' !== $is['dark'] ) {
			$why = array(
				'late' => 'many files of the website were moved or got other rights after the backup',
				'long' => 'there are too many files for the time of one request',
			);
			return ' GuardNgin could not compare its files with the website: ' . ( isset( $why[ $is['dark'] ] ) ? $why[ $is['dark'] ] : 'the names in it are written in another way' ) . '.';
		}
		return ' Its files were compared with the website' . ( $is['few'] ? '. Not in it: ' . $is['few'] . ', too few for a fault of the backup.' : ': none is missing.' );
	}

	/**
	 * Are the functions of PHP there?
	 *
	 * @return bool
	 */
	private static function can() {
		return GuardNgin_Sight::can( 'fopen', 'fseek', 'fread', 'fclose', 'filesize', 'scandir', 'lstat' );
	}

	// ---------------------------------------------------------------- Compare.

	/**
	 * The step: every backup that was not compared yet, the newest one first. The place stands in the option, so the next night goes on
	 * where this one has stopped.
	 *
	 * @param GuardNgin_Job $job In data: names = seconds in this round.
	 * @return array|null No items: GuardNgin_Check_Backup::run() says what was found.
	 */
	public static function all( $job ) {
		if ( GuardNgin_Site::readonly() || GuardNgin_Backup_New::is_running() || ! self::can() ) {
			return array();
		}
		$job->data += array( 'names' => 0 );
		$list       = array_filter( (array) get_option( 'updraft_backup_history', array() ), 'is_array' );
		krsort( $list );
		$s         = self::state();
		$s['sets'] = array_intersect_key( $s['sets'], $list );
		$first     = true;
		foreach ( $list as $time => $b ) {
			$zips = is_numeric( $time ) ? self::zips( $b ) : array();
			if ( ! $zips ) {
				continue;
			}
			$new   = $first && GuardNgin_Runner::$timed;
			$first = false;
			$id    = self::id( $b );
			if ( isset( $s['sets'][ $time ] ) && $s['sets'][ $time ]['id'] === $id ) {
				continue;
			}
			foreach ( array_merge( ...array_values( $zips ) ) as $file ) {
				// Nobody has opened it yet, or it is damaged, and that is said already.
				if ( '' !== GuardNgin_Backup_Look::known( $file, (int) GuardNgin_Sight::ask( 'filesize', $file ) ) ) {
					continue 2;
				}
			}
			if ( $job->data['names'] >= ( $new ? self::TIME : self::OLD ) ) {
				return array();
			}
			$start = microtime( true );
			if ( ! isset( $s['work']['id'] ) || $s['work']['id'] !== $id || $s['work']['time'] !== (int) $time ) {
				$s['work'] = array( 'id' => $id, 'time' => (int) $time, 'tries' => 0, 'spent' => 0, 'parts' => array(), 'dark' => '' );
			}
			$done                = self::compare( $s, $zips );
			$job->data['names'] += microtime( true ) - $start;
			$s['work']['spent'] += microtime( true ) - $start;
			if ( $done ) {
				// Broken off in the middle of a part: what was found in it has no border and no folder yet.
				$s['work']['parts'] = array_filter( $s['work']['parts'], static function ( $p ) {
					return $p['end'];
				} );
				$s['sets'][ $time ] = array_intersect_key( $s['work'], array_flip( array( 'id', 'parts', 'dark' ) ) );
				$s['work']          = array();
			}
			update_option( self::STATE, $s, false );
			if ( ! $done || ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		return array();
	}

	/**
	 * Go on with one backup.
	 *
	 * @param array $s    State, its place in work is changed.
	 * @param array $zips See zips().
	 * @return bool Is it finished?
	 */
	private static function compare( &$s, $zips ) {
		if ( $s['work']['tries'] >= self::TRIES || $s['work']['spent'] >= self::MOST ) {
			$s['work']['dark'] = 'long';
			return true;
		}
		++$s['work']['tries'];
		update_option( self::STATE, $s, false ); // First the note: PHP can be killed in here.
		foreach ( $zips as $part => $files ) {
			$p = isset( $s['work']['parts'][ $part ] ) ? $s['work']['parts'][ $part ] : array( 'at' => '', 'end' => false, 'n' => 0, 'bytes' => 0, 'late' => 0, 'large' => 0, 'found' => 0, 'other' => array( 0, 0, 0 ), 'in' => array(), 'where' => '', 'twins' => 0 );
			if ( $p['end'] ) {
				continue;
			}
			$twins = 0;
			$names = self::names( $files, $twins );
			if ( ! is_array( $names ) ) {
				$s['work']['dark'] = null === $names ? 'long' : 'other';
				return true;
			}
			$p['twins'] = $twins;
			$p['end']   = self::walk( $part, $names, $s['work']['time'], $p );
			unset( $names );
			if ( $p['end'] ) {
				$p['runs'] = ( $p['n'] || $p['other'][1] ) && self::runs( $files[0] );
				$p         = self::sum( $p );
				if ( ! $p ) {
					$s['work']['dark'] = 'other';
					return true;
				}
			}
			$s['work']['parts'][ $part ] = $p;
			if ( ! $p['end'] || ! GuardNgin_Job::more() ) {
				break;
			}
		}
		$s['work']['tries'] = 0;
		foreach ( $zips as $part => $files ) {
			if ( empty( $s['work']['parts'][ $part ]['end'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A part was walked through to its end.
	 *
	 * @param array $p Findings.
	 * @return array|null Null = the names in the zips are written in another way, so nothing is proven.
	 */
	private static function sum( $p ) {
		list( $yes, $no, $bytes ) = $p['other'];
		if ( $yes > $no ) {
			// Names with other letters than English ones stand in the zips as on the disk. So the ones that were not found are missing too.
			$p['n']     += $no;
			$p['bytes'] += $bytes;
		} else {
			$p['late'] += $no; // Some programs write such names in another way. Nobody knows.
		}
		if ( ! $p['found'] && $p['n'] ) {
			return null;
		}
		$p['bytes'] += $p['twins'] || $p['runs'] ? $p['large'] : 0;
		arsort( $p['in'] );
		$p['where'] = $p['in'] ? (string) key( $p['in'] ) : '';
		return array( 'end' => true ) + array_intersect_key( $p, array_flip( array( 'n', 'bytes', 'late', 'where', 'twins', 'runs' ) ) );
	}

	/**
	 * The names in all zips of a part, as sums.
	 *
	 * @param string[] $files Paths.
	 * @param int      $twins Gets the number of zips that have the same names as another one.
	 * @return string[]|bool|null 4096 texts, each with the sums of 8 bytes that belong to it. False = a zip cannot be read. Null = the time was up.
	 */
	private static function names( $files, &$twins ) {
		$until = microtime( true ) + self::BUILD;
		$names = array_fill( 0, 4096, '' );
		$seen  = array();
		foreach ( $files as $file ) {
			$n   = 0;
			$sum = str_repeat( "\0", 16 );
			$ok  = GuardNgin_Backup_Look::each_name( $file, static function ( $name ) use ( &$names, &$n, &$sum ) {
				$p = strpos( $name, '/' );
				if ( false === $p || '/' === substr( $name, -1 ) ) {
					return; // A folder.
				}
				$m                        = md5( substr( $name, $p + 1 ), true );
				$names[ self::shelf( $m ) ] .= substr( $m, 2, 8 );
				$sum                      = $sum ^ $m;
				++$n;
			}, $until );
			if ( ! $ok ) {
				return $ok;
			}
			$twins       += $n >= self::FILES && isset( $seen[ $n . $sum ] ) ? 1 : 0;
			$seen[ $n . $sum ] = 1;
		}
		return $names;
	}

	/**
	 * Which of the 4096 texts has this sum?
	 *
	 * @param string $m Sum.
	 * @return int
	 */
	private static function shelf( $m ) {
		return ( ord( $m[0] ) << 4 ) | ( ord( $m[1] ) >> 4 );
	}

	/**
	 * Is this name in the zips?
	 *
	 * @param string[] $names See names().
	 * @param string   $name  Path in the part.
	 * @return bool
	 */
	private static function has( $names, $name ) {
		$m  = md5( $name, true );
		$in = $names[ self::shelf( $m ) ];
		$is = substr( $m, 2, 8 );
		for ( $p = strpos( $in, $is ); false !== $p; $p = strpos( $in, $is, $p + 1 ) ) {
			if ( 0 === $p % 8 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The folder of a part.
	 *
	 * @param string $part Part.
	 * @return string
	 */
	private static function folder( $part ) {
		if ( 'uploads' !== $part ) {
			return 'plugins' === $part ? WP_PLUGIN_DIR : WP_CONTENT_DIR . '/themes';
		}
		$other = is_multisite() && ! is_main_site(); // UpdraftPlus takes the folder of the main website, and the others are in it.
		$other && switch_to_blog( get_main_site_id() );
		$dir = wp_get_upload_dir()['basedir'];
		$other && restore_current_blog();
		return $dir;
	}

	/**
	 * Go through the folder of a part, as far as the time goes.
	 *
	 * @param string   $part  Part.
	 * @param string[] $names See names().
	 * @param int      $time  Time of the backup.
	 * @param array    $p     Findings, changed: at = place, n and bytes = missing, late = nobody knows, found, other = names with other letters
	 *                        (found, not found, bytes of these), in = year and month => files.
	 * @return bool Is it finished?
	 */
	private static function walk( $part, $names, $time, &$p ) {
		$base  = self::folder( $part );
		$from  = strlen( $base ) + 1;
		$until = $time - self::SURE;
		$rules = GuardNgin_Goes_Set::rules( $part );
		$own   = wp_normalize_path( GuardNgin_Tools::updraft_dir() ) . '/';
		$most  = defined( 'UPDRAFTPLUS_SKIP_FILE_OVER_SIZE' ) && UPDRAFTPLUS_SKIP_FILE_OVER_SIZE ? UPDRAFTPLUS_SKIP_FILE_OVER_SIZE : PHP_INT_MAX;
		// It saves these too, and leaves one out only after two tries that broke off. Then it says so itself, and a new backup would not help.
		$large = defined( 'UPDRAFTPLUS_WARN_FILE_SIZE' ) ? UPDRAFTPLUS_WARN_FILE_SIZE : 250 * MB_IN_BYTES;
		$out   = array(); // Folder => does UpdraftPlus leave it out, or was it put here after the backup?
		$moved = array(); // Folder of uploads => has it got another name or place since?
		$each  = static function ( $f, $stat ) use ( $part, $names, $base, $from, $until, $rules, $own, $most, $large, &$p, &$out, &$moved ) {
			// UpdraftPlus never saves a file without a date.
			if ( ! $stat || 0100000 !== ( $stat['mode'] & 0170000 ) || $stat['mtime'] >= $until || $stat['mtime'] <= 0 ) {
				return;
			}
			$full  = $f->getPathname();
			$name  = substr( $full, $from );
			$plain = ! preg_match( '~[^\x20-\x7e]~', $name );
			if ( self::has( $names, $name ) ) {
				++$p['found'];
				$p['other'][0] += $plain ? 0 : 1;
				return;
			}
			if ( $stat['size'] > $most || 0 === strpos( wp_normalize_path( $full ), $own ) || self::is_out( $part, $rules, $base, $name, $until, $out ) || ! GuardNgin_Sight::ask( 'is_readable', $full ) ) {
				return;
			}
			if ( self::changed( $stat, $full ) >= $until || ( 'uploads' === $part && self::is_moved( $base, $name, $until, $moved ) ) ) {
				++$p['late']; // It has an old date, and it was written, moved or got other rights after the backup began.
				return;
			}
			if ( ! $plain ) {
				++$p['other'][1];
				$p['other'][2] += $stat['size'] > $large ? 0 : $stat['size'];
				return;
			}
			++$p['n'];
			$p[ $stat['size'] > $large ? 'large' : 'bytes' ] += $stat['size'];
			// Only folders with a year: others can have a name that is nobody's business.
			if ( 'uploads' === $part && preg_match( '~^(?:19|20)\d\d(?:/[01]\d(?=/))?(?=/)~', $name, $m ) ) {
				$p['in'][ $m[0] ] = 1 + ( isset( $p['in'][ $m[0] ] ) ? $p['in'][ $m[0] ] : 0 );
			}
		};
		return GuardNgin_Tools::walk( $base, $each, $p['at'] );
	}

	/**
	 * When was it changed the last time?
	 *
	 * @param array  $stat Of lstat().
	 * @param string $path Path.
	 * @return int
	 */
	private static function changed( $stat, $path ) {
		return $stat['ctime'] - ( is_callable( self::$older ) ? call_user_func( self::$older, $path ) : self::$older );
	}

	/**
	 * Has a folder of uploads got another name or place after the backup? Then its files are in the zip with their old names. A new file in a
	 * folder changes both times of the folder, another name only one.
	 *
	 * @param string $base  Folder of the part.
	 * @param string $name  Path of a file in it.
	 * @param int    $until From then on it counts.
	 * @param array  $moved What is known, changed.
	 * @return bool
	 */
	private static function is_moved( $base, $name, $until, &$moved ) {
		$moved = count( $moved ) > 2000 ? array() : $moved;
		for ( $up = dirname( $name ); '.' !== $up; $up = dirname( $up ) ) {
			if ( ! isset( $moved[ $up ] ) ) {
				$stat         = GuardNgin_Sight::stat( $base . '/' . $up );
				$moved[ $up ] = $stat && $stat['ctime'] > $stat['mtime'] && self::changed( $stat, $base . '/' . $up ) >= $until;
			}
			if ( $moved[ $up ] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is this file no business of the backup?
	 *
	 * @param string   $part  Part.
	 * @param string[] $rules What UpdraftPlus leaves out.
	 * @param string   $base  Folder of the part.
	 * @param string   $name  Path in it.
	 * @param int      $until What came later is not counted.
	 * @param array    $out   What is known about the folders, changed.
	 * @return bool
	 */
	private static function is_out( $part, $rules, $base, $name, $until, &$out ) {
		$out = count( $out ) > 2000 ? array() : $out;
		for ( $up = dirname( $name ); '.' !== $up; $up = dirname( $up ) ) {
			if ( ! isset( $out[ $up ] ) ) {
				$out[ $up ] = '' !== GuardNgin_Goes_Set::skips( $rules, $part, $base, $up, true );
				if ( ! $out[ $up ] && 'uploads' !== $part && false === strpos( $up, '/' ) ) {
					// A new version is put in place as a whole folder: its files are older than that.
					$stat       = GuardNgin_Sight::stat( $base . '/' . $up );
					$out[ $up ] = ! $stat || self::changed( $stat, $base . '/' . $up ) >= $until;
				}
			}
			if ( $out[ $up ] ) {
				return true;
			}
		}
		return '' !== GuardNgin_Goes_Set::skips( $rules, $part, $base, $name, false );
	}
}
