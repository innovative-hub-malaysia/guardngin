<?php
/**
 * Files that PHP and OpenSSL leave in the folders of WordPress. Two kinds are known: a log of PHP errors in the folder of the
 * file that failed, and wp-admin/.rnd, some random bytes. Everything else there can be a hack: GuardNgin_Check_Files shows it.
 *
 * A file goes only when all is sure: it is what its name says, nothing writes to it or names it, and the newest complete
 * backup on the server holds the same bytes. One file after the other, by its full name, and the website is tested.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Leftovers
 */
class GuardNgin_Leftovers {

	/** Option: time of the check, files = name => sum of the ones that can go. */
	const OPTION = 'guardngin_leftovers';

	/** The fix. */
	const FIX = 'known-files';

	/** A larger file is not read. */
	const MAX = 64 * MB_IN_BYTES;

	/** Files in one round, and days until the check does not count any more. */
	const MOST = 20;
	const DAYS = 2;

	/** Exact size of the file of OpenSSL. */
	const RANDOM = 1024;

	/**
	 * A log says what goes wrong, and "Errors" counts the last 7 days with it. So it stays that long after its last line.
	 */
	const QUIET = 7 * DAY_IN_SECONDS;

	/** Start of a line in a log of PHP. */
	const LINE = '~^\[(\d{2}-[A-Z][a-z]{2}-\d{4} \d{2}:\d{2}:\d{2})(?: ([\w/+:-]+))?\] ~m';

	/** Seconds that one file can take: it is read twice, and once in the backup. */
	const NEED = 8;

	/**
	 * Which kind is it, by its name?
	 *
	 * @param string $name Path in the folder of WordPress.
	 * @return string log, random, or empty: not known.
	 */
	public static function kind( $name ) {
		if ( 'wp-admin/.rnd' === $name ) {
			return 'random';
		}
		return preg_match( '~^wp-(?:admin|includes)/(?:[^\0]+/)?error_log$~D', $name ) ? 'log' : '';
	}

	/**
	 * Files with a known name.
	 *
	 * @return array Names.
	 */
	public static function find() {
		$out  = is_link( ABSPATH . 'wp-admin/.rnd' ) || file_exists( ABSPATH . 'wp-admin/.rnd' ) ? array( 'wp-admin/.rnd' ) : array();
		$todo = array( 'wp-admin', 'wp-includes' );
		while ( $todo ) {
			$dir   = array_shift( $todo );
			$names = is_link( ABSPATH . $dir ) || ! is_dir( ABSPATH . $dir ) || ! is_readable( ABSPATH . $dir ) ? array() : (array) scandir( ABSPATH . $dir );
			foreach ( array_diff( $names, array( '.', '..' ) ) as $name ) {
				$path = ABSPATH . $dir . '/' . $name;
				if ( 'error_log' === $name && ( is_link( $path ) || ! is_dir( $path ) ) ) {
					$out[] = $dir . '/' . $name;
				} elseif ( ! is_link( $path ) && is_dir( $path ) ) {
					$todo[] = $dir . '/' . $name;
				}
			}
		}
		return $out;
	}

	/**
	 * Is the file what its name says?
	 *
	 * @param string   $name Path in the folder of WordPress.
	 * @param int|null $now  Time.
	 * @return array is = odd (a person must look inside), used, grows, new or good, why = reason, and for a good one size,
	 *               time, sum.
	 */
	public static function look( $name, $now = null ) {
		$now  = null === $now ? time() : $now;
		$path = ABSPATH . $name;
		$kind = self::kind( $name );
		$odd  = static function ( $why ) {
			return array( 'is' => 'odd', 'why' => $why );
		};
		clearstatcache( true, $path );
		if ( ! $kind ) {
			return $odd( 'not known' );
		}
		if ( ! is_link( $path ) && ! file_exists( $path ) ) {
			return $odd( 'not there any more' );
		}
		if ( is_link( $path ) || ! is_file( $path ) || realpath( $path ) !== realpath( ABSPATH ) . '/' . $name ) {
			return $odd( 'a link, or not a file' );
		}
		$stat = lstat( $path );
		if ( ! $stat || 1 !== (int) $stat['nlink'] ) {
			return $odd( 'has a second name' );
		}
		if ( fileowner( ABSPATH . 'wp-load.php' ) !== $stat['uid'] ) {
			return $odd( 'has another owner than WordPress' );
		}
		if ( 'random' === $kind && self::RANDOM !== $stat['size'] ) {
			return $odd( 'has not the size of a file of OpenSSL' );
		}
		if ( $stat['size'] > self::MAX ) {
			return $odd( 'too large to look inside' );
		}
		$read = self::read( $path );
		if ( ! $read || $read['size'] !== $stat['size'] ) {
			return $odd( 'cannot be read' );
		}
		if ( $read['code'] ) {
			return $odd( 'has PHP code in it' );
		}
		$good = array( 'is' => 'good', 'why' => '', 'size' => $stat['size'], 'time' => $stat['mtime'], 'sum' => $read['sum'] );
		if ( 'random' === $kind ) {
			return $good;
		}
		if ( ! preg_match( self::LINE, $read['first'], $m, PREG_OFFSET_CAPTURE ) || $m[0][1] ) {
			return $odd( 'does not begin like a log of PHP' );
		}
		$ini = (string) ini_get( 'error_log' );
		if ( path_is_absolute( $ini ) && realpath( $ini ) === realpath( $path ) ) {
			return array( 'is' => 'used', 'why' => 'PHP of this server writes its log there' );
		}
		$last = self::last_line( $read['end'] );
		if ( ! $last ) {
			return $odd( 'its last lines are not those of a log of PHP' );
		}
		$last = max( $last, $stat['mtime'] );
		if ( $last > $now - self::QUIET ) {
			return array( 'is' => $last > $now - DAY_IN_SECONDS ? 'grows' : 'new', 'why' => 'last line ' . wp_date( 'Y-m-d H:i', $last ) );
		}
		return $good;
	}

	/**
	 * Read the whole file in pieces.
	 *
	 * @param string $path File.
	 * @return array|null size, sum, first and end = text, code = is there PHP code in it?
	 */
	private static function read( $path ) {
		$h = is_readable( $path ) ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions
		$r = $h ? self::sum( $h ) : null;
		$h && fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $r;
	}

	/**
	 * Size, sum and content of an open file.
	 *
	 * @param resource $h File.
	 * @return array
	 */
	private static function sum( $h ) {
		$hash = hash_init( 'sha256' );
		$r    = array( 'size' => 0, 'sum' => '', 'first' => '', 'end' => '', 'code' => false );
		while ( ! feof( $h ) ) {
			$text = fread( $h, MB_IN_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( false === $text || ( '' === $text && ! feof( $h ) ) ) {
				break;
			}
			hash_update( $hash, $text );
			$r['size'] += strlen( $text );
			$r['first'] = strlen( $r['first'] ) < 200 ? substr( $r['first'] . $text, 0, 200 ) : $r['first'];
			$text       = $r['end'] . $text; // The end of the piece before: code can stand across the border.
			$r['code']  = $r['code'] || preg_match( '~<\?(?:php|=|\s)|<script[^>]+php~i', $text );
			$r['end']   = substr( $text, -64 * KB_IN_BYTES );
		}
		$r['sum'] = hash_final( $hash );
		return $r;
	}

	/**
	 * Time of the last line that has one.
	 *
	 * @param string $text End of a log.
	 * @return int 0 = none can be read.
	 */
	private static function last_line( $text ) {
		$out = 0;
		preg_match_all( self::LINE, $text, $all, PREG_SET_ORDER );
		foreach ( $all as $m ) {
			$out = max( $out, (int) strtotime( $m[1] . ' ' . ( empty( $m[2] ) ? 'UTC' : $m[2] ) ) );
		}
		return $out;
	}

	/**
	 * The newest complete backup, when files of WordPress can be looked up in it.
	 *
	 * @return array why = reason when not (none, without, away, zip), time, zips = paths.
	 */
	public static function backup() {
		$backup = GuardNgin_Runner::load( 'backup' );
		$time   = $backup::last_complete();
		if ( ! $time ) {
			return array( 'why' => 'none' );
		}
		$all  = (array) get_option( 'updraft_backup_history', array() );
		$set  = isset( $all[ $time ] ) ? (array) $all[ $time ] : array();
		$zips = array();
		if ( empty( $set['wpcore'] ) ) {
			return array( 'why' => 'without', 'time' => $time );
		}
		foreach ( array_values( (array) $set['wpcore'] ) as $n => $name ) {
			$zip = GuardNgin_Tools::updraft_dir() . '/' . basename( (string) $name );
			$key = 'wpcore' . ( $n ? $n : '' ) . '-size';
			if ( ! is_file( $zip ) || ( ! empty( $set[ $key ] ) && (int) $set[ $key ] !== filesize( $zip ) ) ) {
				return array( 'why' => 'away', 'time' => $time );
			}
			$zips[] = $zip;
		}
		return array( 'why' => class_exists( 'ZipArchive' ) ? '' : 'zip', 'time' => $time, 'zips' => $zips );
	}

	/**
	 * Which of these zip files holds the same bytes? Only the list and this one entry are read, nothing is unpacked.
	 *
	 * @param string $name File.
	 * @param array  $file Its size and sum.
	 * @param array  $zips Paths.
	 * @return string Name of the zip. Empty = none.
	 */
	public static function held( $name, $file, $zips ) {
		foreach ( $zips as $path ) {
			$h = self::entry( $path, $name, $file['size'] );
			if ( $h ) {
				$r = self::sum( $h[1] );
				fclose( $h[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				$h[0]->close();
				if ( $r['size'] === $file['size'] && $r['sum'] === $file['sum'] ) {
					return basename( $path );
				}
			}
		}
		return '';
	}

	/**
	 * Open one entry of a zip.
	 *
	 * @param string $path Zip.
	 * @param string $name Entry.
	 * @param int    $size Size that it must have.
	 * @return array|null The zip and the open entry.
	 */
	private static function entry( $path, $name, $size ) {
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return null;
		}
		$is = $zip->statName( $name );
		$h  = $is && (int) $is['size'] === $size ? $zip->getStream( $name ) : false;
		if ( ! $h ) {
			$zip->close();
			return null;
		}
		return array( $zip, $h );
	}

	/**
	 * The check. Only looks.
	 *
	 * @param GuardNgin_Job $job     Place.
	 * @param callable      $unnamed Is this name in no PHP file? See GuardNgin_Check_Housekeeping.
	 * @return array|null
	 */
	public static function check( $job, $unnamed ) {
		$t = 'GuardNgin_Tools';
		if ( ! isset( $job->data['todo'] ) ) {
			$job->data = array( 'todo' => array_slice( self::find(), 0, 200 ), 'found' => array() );
		}
		$backup = $job->data['todo'] || $job->data['found'] ? self::backup() : array( 'why' => 'none' );
		while ( $job->data['todo'] ) {
			$name = $job->data['todo'][0];
			$look = self::look( $name );
			if ( 'random' === self::kind( $name ) && 'good' === $look['is'] ) {
				$named = $unnamed( $job, $name );
				if ( null === $named ) {
					return null;
				}
				$look['is'] = $named ? $named : 'good';
			}
			if ( 'good' === $look['is'] ) {
				$look['is'] = $backup['why'];
				if ( ! $backup['why'] && ! self::held( $name, $look, $backup['zips'] ) ) {
					$look['is'] = $look['time'] > $backup['time'] ? 'later' : 'other';
				}
				$look['is'] = $look['is'] ? $look['is'] : 'go';
			}
			// An odd one is a point of "Files".
			$job->data['found'][ $look['is'] ][ $name ] = 'go' === $look['is'] ? $look['sum'] : $look['why'];
			array_shift( $job->data['todo'] );
			if ( $job->data['todo'] && ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		$found = $job->data['found'];
		unset( $found['odd'] );
		$go = isset( $found['go'] ) ? array_slice( $found['go'], 0, self::MOST, true ) : array();
		if ( ! GuardNgin_Runner::readonly() ) {
			$go ? update_option( self::OPTION, array( 'time' => time(), 'files' => $go ), false ) : delete_option( self::OPTION );
		}
		$out = $go ? array( $t::item( 'house-files', 'fix', 'Files that PHP or OpenSSL left behind: ' . count( $found['go'] ), $t::join( array_keys( $found['go'] ), 6 ) . '. Nothing needs them, and the backup of ' . wp_date( 'Y-m-d', $backup['time'] ) . ' holds them. GuardNgin deletes them one by one and tests the website.', self::FIX ) ) : array();
		return array_merge( $out, self::points( $found ) );
	}

	/**
	 * The points for the files that stay.
	 *
	 * @param array $found State => name => reason.
	 * @return array
	 */
	private static function points( $found ) {
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$list = static function ( $is ) use ( $found ) {
			return isset( $found[ $is ] ) ? $found[ $is ] : array();
		};
		if ( $list( 'grows' ) ) {
			$name  = key( $list( 'grows' ) );
			$out[] = $t::item( 'house-files-log', 'ask', 'PHP writes errors into the folders of WordPress: ' . count( $list( 'grows' ) ), $t::join( array_keys( $list( 'grows' ) ), 6 ) . '. The last one: ' . self::last_error( $name ) . ' Update the plugin or theme that is named there, or ask who made it. GuardNgin deletes the file when it has no new line for 7 days.' );
		}
		$texts = array(
			'none'    => 'There is no complete backup yet. Make one: Settings > UpdraftPlus Backups > Backup Now.',
			'without' => 'The newest complete backup has no files of WordPress itself. With UpdraftPlus Premium, switch it on: Settings > UpdraftPlus Backups > Settings > WordPress core. Or leave the files, they do no harm.',
			'away'    => 'The newest complete backup is not whole on the server any more, only in the remote storage. GuardNgin can look into a backup only on the server. Leave the files, they do no harm, or let the hosting company delete them.',
			'zip'     => 'PHP of this server cannot open zip files, so GuardNgin cannot look into the backup. Ask the hosting company to switch on the PHP module zip.',
			'other'   => 'The newest complete backup does not hold the same file. Look in UpdraftPlus whether files are left out of the backup of WordPress core. Or leave the files, they do no harm.',
		);
		foreach ( $texts as $is => $text ) {
			if ( $list( $is ) ) {
				$out[] = $t::item( 'house-files-backup', 'ask', 'Leftover files that are not proven to be in a backup: ' . count( $list( $is ) ), $t::join( array_keys( $list( $is ) ), 6 ) . '. ' . $text );
			}
		}
		$wait = array();
		foreach ( array( 'new' => 'younger than 7 days', 'later' => 'waits for the next complete backup', 'used' => 'the log in use', 'named' => 'a PHP file here names it', 'unread' => 'not all PHP files could be read, so it is not known whether something uses it' ) as $is => $why ) {
			foreach ( array_keys( $list( $is ) ) as $name ) {
				$wait[] = $name . ' (' . $why . ')';
			}
		}
		if ( $wait ) {
			$out[] = $t::item( 'house-files-wait', 'info', 'Leftover files that stay for now: ' . count( $wait ), $t::join( $wait, 6 ) . '. There is nothing to do.' );
		}
		return $out;
	}

	/**
	 * Last error in a log, without personal data.
	 *
	 * @param string $name File.
	 * @return string
	 */
	private static function last_error( $name ) {
		$errors = GuardNgin_Runner::load( 'errors' );
		preg_match_all( '~^\[[^\]\n]+\] (.+)$~m', GuardNgin_Tools::tail( ABSPATH . $name, 64 * KB_IN_BYTES ), $m );
		return $m[1] ? rtrim( substr( $errors::mask( preg_replace( '~^PHP [\w ]+:\s+~', '', end( $m[1] ) ) ), 0, 220 ), '.' ) . '.' : 'it could not be read.';
	}

	/**
	 * Delete the files that the check found, one by one, and test the website.
	 *
	 * @return array ok, message.
	 */
	public static function delete() {
		return GuardNgin_Htaccess::work(
			self::FIX,
			static function () {
				$todo = GuardNgin_Steps::step(
					'files',
					static function () {
						$kept = get_option( self::OPTION );
						return is_array( $kept ) && isset( $kept['time'], $kept['files'] ) && $kept['time'] > time() - self::DAYS * DAY_IN_SECONDS ? (array) $kept['files'] : array();
					}
				);
				if ( ! $todo ) {
					return array( 'ok' => false, 'message' => 'The check of these files is too old. It runs again in the next round. Nothing was deleted.', 'later' => 1 );
				}
				$was  = GuardNgin_Htaccess::look();
				$slow = GuardNgin_Steps::too_slow();
				if ( ! is_array( $was ) || $slow ) {
					return array( 'ok' => false, 'message' => $slow ? $slow : 'The website could not be tested, so nothing was deleted.', 'later' => true );
				}
				$gone = array();
				$stay = array();
				foreach ( $todo as $name => $sum ) {
					$r = GuardNgin_Steps::step(
						'delete ' . $name,
						static function () use ( $name, $sum ) {
							return self::drop( $name, $sum );
						},
						self::NEED
					);
					if ( $r['ok'] ) {
						$gone[ $name ] = $r;
					} else {
						$stay[] = $name . ' (' . $r['why'] . ')';
					}
				}
				$stay = $stay ? ' Not deleted: ' . GuardNgin_Tools::join( $stay, 6 ) . '.' : '';
				if ( ! $gone ) {
					return array( 'ok' => false, 'message' => 'Nothing was deleted.' . $stay, 'later' => true );
				}
				$text = 'Deleted ' . count( $gone ) . ': ' . implode( ', ', array_column( $gone, 'text' ) ) . '.' . $stay;
				if ( true === GuardNgin_Htaccess::look( $was ) ) {
					return array( 'ok' => true, 'message' => $text . ' The website answers as before.' );
				}
				$back = GuardNgin_Steps::step(
					'back',
					static function () use ( $gone ) {
						$n = 0;
						foreach ( $gone as $name => $r ) {
							$n += self::back( $name, $r ) ? 1 : 0;
						}
						return $n;
					}
				);
				return array( 'ok' => false, 'message' => $text . ' The website does not answer as before. GuardNgin put ' . $back . ' of ' . count( $gone ) . ' files back from the backup. Look at the website now.', 'later' => true );
			}
		);
	}

	/**
	 * Delete one file. Everything is looked at again: hours can lie between the check and this.
	 *
	 * @param string $name File.
	 * @param string $sum  Its sum in the check.
	 * @return array ok, why, and for History text, size, time, sum, mode, zip.
	 */
	private static function drop( $name, $sum ) {
		$look = self::look( $name );
		if ( 'good' !== $look['is'] || $look['sum'] !== $sum ) {
			return array( 'ok' => false, 'why' => $look['why'] ? $look['why'] : 'changed since the check' );
		}
		$backup = self::backup();
		$zip    = $backup['why'] ? '' : self::held( $name, $look, $backup['zips'] );
		if ( ! $zip ) {
			return array( 'ok' => false, 'why' => 'not in the newest complete backup' );
		}
		$path = ABSPATH . $name;
		$mode = fileperms( $path ) & 0777;
		clearstatcache( true, $path );
		if ( is_link( $path ) || filesize( $path ) !== $look['size'] || filemtime( $path ) !== $look['time'] ) {
			return array( 'ok' => false, 'why' => 'it changes just now' );
		}
		// Not wp_delete_file(): a plugin can change the name there.
		if ( ! @unlink( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			return array( 'ok' => false, 'why' => 'the server did not allow it' );
		}
		$text = $name . ' (' . ( 'log' === self::kind( $name ) ? 'log of PHP errors' : 'random data of OpenSSL' ) . ', ' . number_format( $look['size'] ) . ' bytes, of ' . wp_date( 'Y-m-d', $look['time'] ) . ', in the backup ' . $zip . ')';
		// At once: when PHP dies before the end of the test, History knows what is gone.
		GuardNgin_Events::add( 'fix', self::FIX, 'info', 'A leftover file was deleted', array( 'ok' => true, 'by' => 'automatic', 'message' => 'Deleted ' . $text . '.' ) );
		return array( 'ok' => true, 'why' => '', 'text' => $text, 'size' => $look['size'], 'time' => $look['time'], 'sum' => $sum, 'mode' => $mode, 'zip' => $zip );
	}

	/**
	 * Put one file back from the backup. Never over a file that is there again.
	 *
	 * @param string $name File.
	 * @param array  $was  What drop() gave.
	 * @return bool
	 */
	private static function back( $name, $was ) {
		$path = ABSPATH . $name;
		$from = file_exists( $path ) || is_link( $path ) ? null : self::entry( GuardNgin_Tools::updraft_dir() . '/' . $was['zip'], $name, $was['size'] );
		if ( ! $from ) {
			return false;
		}
		$to = @fopen( $path, 'xb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		$n  = $to ? stream_copy_to_stream( $from[1], $to ) : 0;
		$to && fclose( $to ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fclose( $from[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$from[0]->close();
		if ( $n !== $was['size'] ) {
			return false;
		}
		chmod( $path, $was['mode'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		touch( $path, $was['time'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return true;
	}
}
