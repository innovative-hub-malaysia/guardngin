<?php
/**
 * Files that PHP and OpenSSL leave in the folders of WordPress. Two kinds are known: a log of PHP errors in the folder of the
 * file that failed, in the public folder or as wp-content/debug.log, and wp-admin/.rnd, some random bytes. Everything else there can be
 * a hack: GuardNgin_Check_Files shows it.
 *
 * A file goes only when all is sure: it is what its name says, nothing writes to it or names it, and a copy in the database
 * is proven, see GuardNgin_Copies. For a larger file the newest complete backup on the server must hold the same bytes. One
 * file after the other, by its full name, and the website is tested.
 *
 * The name alone says nothing: somebody can hide code in a file called error_log. Such a file is never deleted, also not by
 * a click, because a person needs it to see what happened.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-backup-known.php';
require_once __DIR__ . '/class-guardngin-errors-known.php';
require_once __DIR__ . '/class-guardngin-old-ini.php'; // lane log

/**
 * Class GuardNgin_Leftovers
 */
class GuardNgin_Leftovers {

	/** Option: time of the check, files = name => sum of the ones that can go. */
	const OPTION = 'guardngin_leftovers';

	/** Option: time, files = name => what back() needs. Files that are gone while the website is not tested yet. */
	const OPEN = 'guardngin_leftovers_open';

	/** Name of that note for GuardNgin_Steps. */
	const NOTE = 'leftovers';

	/** The fix. */
	const FIX = 'known-files';

	/** A larger file is not read. */
	const MAX = 64 * MB_IN_BYTES;

	/** Files in one round, and days until the check does not count any more. */
	const MOST = 20;
	const DAYS = 2;

	/** So much of the end of a log is looked at for its last messages. */
	const END = 64 * KB_IN_BYTES;

	/** Why a file of another user of the server is not touched. */
	const FOREIGN = 'has another owner than WordPress';

	/** Exact size of the file of OpenSSL. */
	const RANDOM = 1024;

	/**
	 * A log says what goes wrong, and "Errors" counts the last 7 days with it. It stays 30 days after its last line, and until then
	 * visitors cannot open it, see GuardNgin_Logs.
	 */
	const QUIET = 30 * DAY_IN_SECONDS;

	/**
	 * Logs of the whole website. WordPress and PHP write there on purpose, and make the file again when they need it. "Errors" reads them
	 * and says what goes wrong, so here they never ask for anything.
	 */
	const WHOLE = array( 'error_log', 'wp-content/debug.log', 'wp-content/error_log' );

	/** Start of a line in a log of PHP. */
	const LINE = '~^\[(\d{2}-[A-Z][a-z]{2}-\d{4} \d{2}:\d{2}:\d{2})(?: ([\w/+:-]+))?\] ~m';

	/** Other lines that PHP writes below such a line. Messages with several lines have more, so not every line must be known. */
	const KNOWN = '~^(?:\[\d{2}-[A-Z][a-z]{2}-\d{4} \d{2}:\d{2}:\d{2}[^\]\n]*\]|(?:PHP )?Stack trace:|PHP +\d+\. |#\d+ |  thrown in |\s*$)~m';

	/**
	 * What a log never has, and what somebody hides in one: a real sign of a hack. With short_open_tag PHP runs what comes after
	 * each <? also without a space. Only <?xml version= is always a mistake for it, see DOUBTS.
	 */
	const SIGNS = array(
		'has PHP code in it'               => '~<\?(?!xml\s+version=)|<script\s+language\s*=\s*["\']?php~i',
		'has bytes in it that are no text' => '~[\x00-\x08\x0b\x0c\x0e-\x1a\x1c-\x1f\x7f]~',
	);

	/**
	 * What can hide something, but ordinary messages of plugins have it too. Such a log stays, and nobody is alarmed. In real
	 * logs the longest run of letters and numbers was 81, and the longest piece without a space 167.
	 */
	const DOUBTS = array(
		'has XML or a script in it'             => '~<\?|<script[^>]+php~i',
		'has packed data in it'                 => '~[A-Za-z0-9+/=_-]{501}|(?:^[A-Za-z0-9+/=_-]{40,500}\r?\n){8}~m',
		'has a very long piece without a space' => '~[^\s]{2001}~',
	);

	/** What UpdraftPlus writes when it refuses a message for its remote control. */
	const REFUSED = '~^UDRPC \(.*?\): (?:Message was received, but not understood|No message signature found|No signature verification key|Signature verification failed|Exception \(|Could not de|No time set|key_name mismatch|Message dropped|Time in incoming message|a numerical sequence number is required|message with duplicate|message received outside|Obsolete format)~i';

	/** Seconds that one file can take: it is read some times, packed, and once read in the backup. */
	const NEED = 8;

	/**
	 * Which kind is it, by its name?
	 *
	 * @param string $name Path in the folder of WordPress.
	 * @return string log, random, ini, or empty: not known.
	 */
	public static function kind( $name ) {
		if ( 'wp-admin/.rnd' === $name ) {
			return 'random';
		}
		if ( GuardNgin_Old_Ini::NAME === $name ) {
			return 'ini';
		}
		return in_array( $name, self::WHOLE, true ) || preg_match( '~^wp-(?:admin|includes)/(?:[^\0]+/)?error_log$~D', $name ) ? 'log' : '';
	}

	/**
	 * Is it a log?
	 *
	 * @param string $name Path in the folder of WordPress.
	 * @return bool
	 */
	public static function is_log( $name ) {
		return 'log' === self::kind( $name );
	}

	/**
	 * Is wp-content where it usually is? In another place a name of this list would mean another file.
	 *
	 * @param string $name Path in the folder of WordPress.
	 * @return bool True also for a file that is not in wp-content.
	 */
	private static function is_in_place( $name ) {
		return 0 !== strpos( $name, 'wp-content/' ) || ( false !== realpath( ABSPATH ) && realpath( WP_CONTENT_DIR ) === realpath( ABSPATH ) . '/wp-content' );
	}

	/** PHP functions that look() and the copies need. */
	const NEED_PHP = array( 'is_link', 'lstat', 'fileowner', 'filesize', 'fopen', 'fread', 'fclose', 'file_get_contents', 'base64_decode' );

	/**
	 * Does this class take care of wp-content/debug.log here? Then "Errors" has no point of its own about the file. When PHP cannot look
	 * at it, the check of this class says that.
	 *
	 * @return bool
	 */
	public static function has_debug_log() {
		return self::is_in_place( 'wp-content/debug.log' ) && GuardNgin_Sight::there( ABSPATH . 'wp-content/debug.log' );
	}

	/**
	 * Files with a known name.
	 *
	 * @return array Names.
	 */
	public static function find() {
		$out = array();
		foreach ( array_merge( self::WHOLE, array( 'wp-admin/.rnd' ) ) as $name ) {
			if ( GuardNgin_Sight::there( ABSPATH . $name ) && self::is_in_place( $name ) && ! ( self::is_log( $name ) && GuardNgin_Sight::is_dir( ABSPATH . $name ) ) ) {
				$out[] = $name;
			}
		}
		$todo = array( 'wp-admin', 'wp-includes' );
		while ( $todo ) {
			$dir   = array_shift( $todo );
			foreach ( GuardNgin_Sight::ask( 'is_link', ABSPATH . $dir ) ? array() : GuardNgin_Sight::names( ABSPATH . $dir ) as $name ) {
				$path   = ABSPATH . $dir . '/' . $name;
				$folder = ! GuardNgin_Sight::ask( 'is_link', $path ) && GuardNgin_Sight::is_dir( $path );
				if ( 'error_log' === $name && ! $folder ) {
					$out[] = $dir . '/' . $name;
				} elseif ( $folder ) {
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
	 * @return array is = none, odd (a sign of a hack, a person must look inside), unsure (it cannot be judged), used, grows, new
	 *               or good, why = reason, and for a good one size, time, sum.
	 */
	public static function look( $name, $now = null ) {
		$now  = null === $now ? time() : $now;
		$path = ABSPATH . $name;
		$kind = self::kind( $name );
		$odd  = static function ( $why ) {
			return array( 'is' => 'odd', 'why' => $why );
		};
		$unsure = static function ( $why ) {
			return array( 'is' => 'unsure', 'why' => $why );
		};
		clearstatcache( true, $path );
		if ( ! $kind || ( ! is_link( $path ) && ! file_exists( $path ) ) ) {
			return array( 'is' => 'none', 'why' => $kind ? 'not there any more' : 'not known' );
		}
		$whole = in_array( $name, self::WHOLE, true );
		if ( ! self::is_in_place( $name ) ) {
			return array( 'is' => 'none', 'why' => 'not known' );
		}
		if ( is_link( $path ) || ! is_file( $path ) || realpath( $path ) !== realpath( ABSPATH ) . '/' . $name ) {
			return $odd( 'is a link, or not a file' );
		}
		$stat = lstat( $path );
		if ( ! $stat || 1 !== (int) $stat['nlink'] ) {
			return $odd( 'has a second name' );
		}
		if ( fileowner( ABSPATH . 'wp-load.php' ) !== $stat['uid'] ) {
			// PHP or the hosting company can write a log of the whole website as another user.
			return $whole ? $unsure( self::FOREIGN ) : $odd( self::FOREIGN );
		}
		if ( 'random' === $kind && self::RANDOM !== $stat['size'] ) {
			return $unsure( 'has not the size of a file of OpenSSL' );
		}
		if ( $stat['size'] > self::MAX ) {
			return $unsure( 'too large to look inside' );
		}
		$read = self::read( $path );
		if ( ! $read || $read['size'] !== $stat['size'] ) {
			return $unsure( 'cannot be read' );
		}
		if ( 'ini' === $kind ) {
			$text = $stat['size'] > GuardNgin_Old_Ini::MAX ? '' : (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return hash( 'sha256', $text ) === $read['sum'] && GuardNgin_Old_Ini::fits( $text ) ? array( 'is' => 'good', 'why' => '', 'size' => $stat['size'], 'time' => $stat['mtime'], 'sum' => $read['sum'] ) : $unsure( 'has a line that is not known' );
		}
		if ( 'random' === $kind && key( self::SIGNS ) === $read['sign'] ) {
			// One of 64 real ones has these two characters by chance, but no words after them.
			return preg_match( '~<\?[\t\r\n -\x7e]{6}|<script~i', $read['end'] ) ? $odd( $read['sign'] ) : $unsure( 'has the characters <? in it' );
		}
		if ( $read['sign'] && 'log' === $kind ) {
			return isset( self::SIGNS[ $read['sign'] ] ) ? $odd( $read['sign'] ) : $unsure( $read['sign'] );
		}
		if ( $read['lost'] ) {
			return $unsure( 'PHP could not search all of it' );
		}
		$good = array( 'is' => 'good', 'why' => '', 'size' => $stat['size'], 'time' => $stat['mtime'], 'sum' => $read['sum'] );
		if ( 'random' === $kind ) {
			return $good;
		}
		if ( ! preg_match( self::LINE, $read['first'], $m, PREG_OFFSET_CAPTURE ) || $m[0][1] ) {
			return $unsure( 'does not begin like a log of PHP' );
		}
		if ( $read['other'] > $read['lines'] / 2 ) {
			return $unsure( 'has mostly lines that are not those of a log of PHP' );
		}
		$ini = function_exists( 'ini_get' ) ? ini_get( 'error_log' ) : null;
		if ( null === $ini ) {
			return array( 'is' => 'used', 'why' => 'PHP of this server does not say where its log is' );
		}
		if ( ! $whole && path_is_absolute( $ini ) && realpath( $ini ) === realpath( $path ) ) {
			return array( 'is' => 'used', 'why' => 'PHP of this server writes its log there' );
		}
		$last = self::last_line( $read['end'] );
		if ( ! $last ) {
			return $unsure( 'its last lines are not those of a log of PHP' );
		}
		$last = max( $last, $stat['mtime'] );
		if ( $last > $now - self::QUIET ) {
			return array( 'is' => ! $whole && $last > $now - DAY_IN_SECONDS && ! self::is_command( $read['end'], $now - DAY_IN_SECONDS ) ? 'grows' : 'new', 'why' => 'last line ' . wp_date( 'Y-m-d H:i', $last ) );
		}
		return $good;
	}

	/**
	 * Are all messages since then from commands that somebody typed on the server? "Errors" does not count those, so there is
	 * nothing to repair here either.
	 *
	 * @param string $end   End of the log.
	 * @param int    $since Time.
	 * @return bool False also when the text does not go back so far.
	 */
	private static function is_command( $end, $since ) {
		$r      = GuardNgin_Errors_Known::messages( $end, $since );
		return $r['n'] && '' === $r['text'] && ( $r['from'] <= $since || strlen( $end ) < self::END );
	}

	/**
	 * Read the whole file in pieces.
	 *
	 * @param string $path File.
	 * @return array|null See sum().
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
	 * @return array size, sum, first and end = text, sign = see SIGNS and DOUBTS, lost = PHP gave up a search, lines,
	 *               other = lines that are not of a log.
	 */
	private static function sum( $h ) {
		$hash  = hash_init( 'sha256' );
		$r     = array( 'size' => 0, 'sum' => '', 'first' => '', 'end' => '', 'sign' => '', 'lost' => false, 'lines' => 0, 'other' => 0 );
		$start = true;
		while ( ! feof( $h ) ) {
			$text = fread( $h, MB_IN_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( false === $text || ( '' === $text && ! feof( $h ) ) ) {
				break;
			}
			hash_update( $hash, $text );
			$r['size']  += strlen( $text );
			$r['first']  = strlen( $r['first'] ) < 200 ? substr( $r['first'] . $text, 0, 200 ) : $r['first'];
			$lines       = substr_count( $text, "\n" );
			$r['lines'] += $lines;
			// A piece can begin in the middle of a line: that one was counted before.
			$r['other'] += max( 0, $lines - (int) preg_match_all( self::KNOWN, $start ? $text : 'x' . $text ) );
			$start       = "\n" === substr( $text, -1 );
			$text        = $r['end'] . $text; // The end of the piece before: code can stand across the border.
			foreach ( self::SIGNS + self::DOUBTS as $why => $sign ) {
				// The first one in the list says the most.
				$is        = $why === $r['sign'] ? 1 : preg_match( $sign, $text );
				$r['lost'] = $r['lost'] || false === $is;
				if ( $is ) {
					$r['sign'] = $why;
					break;
				}
			}
			$r['end'] = substr( $text, -self::END );
		}
		$r['sum'] = hash_final( $hash );
		return $r;
	}

	/**
	 * What a log says, for the person who does not see it any more. Without personal data: a message that a plugin wrote itself
	 * can hold anything, so it is only counted.
	 *
	 * @param string $name File.
	 * @return string Some sentences.
	 */
	public static function tell( $name ) {
		$h = @fopen( ABSPATH . $name, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( ! $h ) {
			return '';
		}
		$n     = array( 'lines' => 0, 'all' => 0, 'first' => 0, 'last' => 0, 'no' => 0, 'no_last' => 0, 'remote' => 0 );
		$text  = array();
		$start = true;
		while ( false !== ( $line = fgets( $h, 8 * KB_IN_BYTES ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			$head        = $start;
			$start       = "\n" === substr( $line, -1 );
			$n['lines'] += $start ? 1 : 0;
			if ( ! $head || ! preg_match( self::LINE, $line, $m ) ) {
				continue;
			}
			++$n['all'];
			$time       = (int) strtotime( $m[1] . ' ' . ( empty( $m[2] ) ? 'UTC' : $m[2] ) );
			$n['first'] = $time && ( ! $n['first'] || $time < $n['first'] ) ? $time : $n['first'];
			$n['last']  = max( $n['last'], $time );
			$line       = rtrim( substr( $line, strlen( $m[0] ) ) );
			if ( 0 === strpos( $line, 'UDRPC' ) ) {
				// Other lines of it can hold keys, when somebody searches a mistake.
				$no           = preg_match( self::REFUSED, $line );
				$n['remote'] += $no ? 0 : 1;
				$n['no']     += $no ? 1 : 0;
				$n['no_last'] = $no ? max( $n['no_last'], $time ) : $n['no_last'];
				continue;
			}
			$line = substr( $line, 0, 400 );
			$key  = preg_replace( '~\d+~', '0', $line );
			$key  = isset( $text[ $key ] ) || count( $text ) < 2000 ? $key : '';
			if ( ! isset( $text[ $key ] ) ) {
				$text[ $key ] = array( 0, $key ? $line : '' );
			}
			++$text[ $key ][0];
		}
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$most = array();
		foreach ( $text as $one ) {
			$say          = self::words( $one[1] );
			$most[ $say ] = ( isset( $most[ $say ] ) ? $most[ $say ] : 0 ) + $one[0];
		}
		arsort( $most );
		$list = array();
		foreach ( array_slice( $most, 0, 3, true ) as $say => $count ) {
			$list[] = number_format( $count ) . ' x ' . $say;
		}
		$count = static function ( $number, $word ) {
			return number_format( $number ) . ' ' . $word . ( 1 === $number ? '' : 's' );
		};
		$say   = $count( $n['lines'], 'line' ) . ', ' . $count( $n['all'], 'message' ) . ' from ' . wp_date( 'Y-m-d', $n['first'] ) . ' to ' . wp_date( 'Y-m-d', $n['last'] ) . '.';
		$say  .= $list ? ' Most often: ' . implode( '; ', $list ) . '.' : '';
		$say  .= $n['no'] ? ' ' . $count( $n['no'], 'message' ) . ' for the remote control of UpdraftPlus ' . ( 1 === $n['no'] ? 'was' : 'were' ) . ' refused, the last one on ' . wp_date( 'Y-m-d', $n['no_last'] ) . '.' : '';
		return $say . ( $n['remote'] ? ' Other lines about the remote control of UpdraftPlus: ' . number_format( $n['remote'] ) . '.' : '' );
	}

	/**
	 * A message of a log for a person.
	 *
	 * @param string $line Message, without its time.
	 * @return string
	 */
	private static function words( $line ) {
		if ( ! preg_match( '~^PHP [A-Z][\w ]*:\s+(.+)$~s', $line, $m ) ) {
			return 0 === strpos( $line, 'WordPress database error' ) ? 'an error of the database (its text is left out)' : 'other messages (their text is left out)';
		}
		return rtrim( substr( GuardNgin_Errors_Known::mask( $m[1] ), 0, 160 ), '. ' );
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
		$time   = GuardNgin_Backup_Known::last_complete();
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
	 * Can this good file go? Its copy comes first, and what is too large for one must be in the backup.
	 *
	 * @param string   $name   File.
	 * @param array    $look   See look().
	 * @param array    $backup See backup().
	 * @param callable $place  Is there a place for one copy more?
	 * @return string go, full, large, or why not: a state of points().
	 */
	private static function way( $name, $look, $backup, $place ) {
		if ( ! GuardNgin_Copies::why_not( ABSPATH . $name, $look['size'] ) ) {
			return $place() ? 'go' : 'full';
		}
		if ( in_array( $name, self::WHOLE, true ) ) {
			// The backup of WordPress itself has no files of wp-content, so nobody is asked for one. It is closed, and it stays.
			return ! $backup['why'] && self::held( $name, $look, $backup['zips'] ) ? 'go' : 'large';
		}
		if ( $backup['why'] ) {
			return $backup['why'];
		}
		return self::held( $name, $look, $backup['zips'] ) ? 'go' : ( $look['time'] > $backup['time'] ? 'later' : 'other' );
	}

	/**
	 * Can visitors read this log?
	 *
	 * @param string $name File.
	 * @return bool|null Null = no clear answer.
	 */
	private static function is_open( $name ) {
		$r    = GuardNgin_Tools::get( site_url( '/' . $name ), array( 'timeout' => 5, 'redirection' => 0, 'limit_response_size' => 300 ) );
		$text = is_readable( ABSPATH . $name ) ? (string) file_get_contents( ABSPATH . $name, false, null, 0, 100 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( '' === $text || ! $r['code'] || $r['code'] >= 500 || 429 === $r['code'] ) {
			return null;
		}
		return 0 === strpos( $r['body'], $text );
	}

	/**
	 * The check. Only looks.
	 *
	 * @param GuardNgin_Job $job     Place.
	 * @param callable      $unnamed Is this name in no PHP file? See GuardNgin_Check_Housekeeping.
	 * @return array|null
	 */
	public static function check( $job, $unnamed ) {
		// look(), GuardNgin_Copies and the comparison with a backup need all of these. Without one of them the step says so.
		if ( ! GuardNgin_Sight::can( ...self::NEED_PHP ) ) {
			return array();
		}
		if ( ! isset( $job->data['todo'] ) ) {
			$job->data = array( 'todo' => array_slice( self::find(), 0, 200 ), 'found' => array(), 'says' => array(), 'open' => array(), 'places' => GuardNgin_Copies::free() );
		}
		$backup = $job->data['todo'] ? self::backup() : array( 'why' => 'none' );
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
				$look['is'] = self::way(
					$name,
					$look,
					$backup,
					static function () use ( $job ) {
						return --$job->data['places'] >= 0;
					}
				);
			}
			if ( 'log' === self::kind( $name ) && ! in_array( $look['is'], array( 'odd', 'none' ), true ) ) {
				if ( 'go' === $look['is'] ) {
					$job->data['says'] += count( $job->data['says'] ) < 3 ? array( $name => self::tell( $name ) ) : array();
				} elseif ( count( $job->data['open'] ) < 5 ) {
					$job->data['open'][ $name ] = self::is_open( $name );
				}
			}
			$job->data['found'][ $look['is'] ][ $name ] = 'go' === $look['is'] ? $look['sum'] : $look['why'];
			if ( 'odd' === $look['is'] ) {
				// For a person who ignores it: with another content it is another file. A link counts with the place where it leads to.
				$job->data['odd'][ $name ] = GuardNgin_Sight::aside(
					static function () use ( $name ) {
						return GuardNgin_Ignored::content( ABSPATH . $name );
					}
				);
			}
			array_shift( $job->data['todo'] );
			if ( $job->data['todo'] && ! GuardNgin_Job::more() ) {
				return null;
			}
		}
		$found = $job->data['found'];
		// Is there any log? Without one the rule against visitors can go after some time.
		GuardNgin_Logs::saw( (bool) array_filter( array_keys( array_merge( array(), ...array_values( array_diff_key( $found, array( 'none' => 1 ) ) ) ) ), array( __CLASS__, 'is_log' ) ) );
		$go = isset( $found['go'] ) ? array_slice( $found['go'], 0, self::MOST, true ) : array();
		if ( ! GuardNgin_Site::readonly() ) {
			$go ? update_option( self::OPTION, array( 'time' => time(), 'files' => $go ), false ) : delete_option( self::OPTION );
		}
		return array_merge( $go ? array( self::point( $found['go'], $job->data['says'] ) ) : array(), self::points( $found, $job->data['open'], isset( $job->data['odd'] ) ? $job->data['odd'] : array() ) );
	}

	/**
	 * The point for the files that go.
	 *
	 * @param array $files Name => sum.
	 * @param array $says  Name => what the log says.
	 * @return array
	 */
	private static function point( $files, $says ) {
		$off  = GuardNgin_Fix_Log::off( self::FIX );
		$text = GuardNgin_Tools::join( array_keys( $files ), 6 ) . '. Nothing needs them. GuardNgin makes a copy of each file in the database, deletes the files one by one and tests the website. ' . ( $off ? 'It does not do this by itself now, a click does it.' : 'It does this by itself in the next night.' ) . ' The copies stay for 30 days, with Undo in History.';
		foreach ( array_filter( $says ) as $name => $say ) {
			$text .= ' ' . $name . ': ' . $say;
		}
		return GuardNgin_Tools::item( 'house-files', 'fix', 'Files that PHP or OpenSSL left behind: ' . count( $files ), $text, self::FIX );
	}

	/**
	 * The points for the files that stay.
	 *
	 * @param array $found State => name => reason.
	 * @param array $open  Name => can visitors read it? Null = not known.
	 * @param array $in    Name of a false file => what is in it, see GuardNgin_Ignored::content().
	 * @return array
	 */
	private static function points( $found, $open, $in ) {
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$list = static function ( $is ) use ( $found ) {
			return isset( $found[ $is ] ) ? $found[ $is ] : array();
		};
		$odd = array();
		foreach ( $list( 'odd' ) as $name => $why ) {
			$odd[] = $name . ' is called ' . basename( $name ) . ', but ' . $why;
		}
		if ( $odd ) {
			$out[] = $t::item( 'house-files-false', 'ask', 'Files that are not what their name says: ' . count( $odd ), $t::join( $odd, 6 ) . '. It can be a hack. Do not delete it: it can show what happened. Ask the hosting company for a copy and look inside.' ) + GuardNgin_Ignored::exact( array( $list( 'odd' ), $in ) );
		}
		$unsure = $list( 'unsure' );
		// A log of the whole website that WordPress may not delete: it stays closed, and the hosting company can take it away.
		$other  = array_keys( array_intersect( array_intersect_key( $unsure, array_flip( self::WHOLE ) ), array( self::FOREIGN ) ) );
		$unsure = array_diff_key( $unsure, array_flip( $other ) );
		if ( $other ) {
			$shut  = array_filter( $other, static function ( $name ) use ( $open ) {
				return isset( $open[ $name ] ) && ! $open[ $name ];
			} );
			$out[] = $t::item( 'house-files-owner', 'info', 'Logs of PHP errors that GuardNgin may not delete: ' . count( $other ), $t::join( $other, 6 ) . '. Another user of this server owns ' . ( 1 === count( $other ) ? 'this file' : 'these files' ) . ', not WordPress.' . ( count( $shut ) === count( $other ) ? ' Visitors cannot open ' . ( 1 === count( $other ) ? 'it.' : 'them.' ) : '' ) . ' There is nothing to do. Only the hosting company can delete ' . ( 1 === count( $other ) ? 'it.' : 'them.' ) );
		}
		if ( $unsure ) {
			$say = array();
			foreach ( $unsure as $name => $why ) {
				$say[] = $name . ' (' . $why . ')';
			}
			$one   = 1 === count( $unsure );
			$only  = isset( $unsure['wp-admin/.rnd'] ) ? 'what ' . ( $one ? 'its name says' : 'their names say' ) : ( $one ? 'a log' : 'logs' );
			$out[] = $t::item( 'house-files-unsure', 'info', 'Leftover files that GuardNgin does not touch: ' . count( $unsure ), $t::join( $say, 6 ) . '. GuardNgin cannot tell that ' . ( $one ? 'this is' : 'these are' ) . ' only ' . $only . ', so ' . ( $one ? 'it stays' : 'they stay' ) . '. There is nothing to do.' );
		}
		$read = array_keys( array_filter( $open ) );
		if ( $read ) {
			$say = $t::join( $read, 6 ) . '. It says a lot about the website and the server. ';
			$why = GuardNgin_Logs::why_not();
			$out[] = $why
				? $t::item( 'house-files-open', 'ask', 'Visitors can read a log of PHP errors: ' . count( $read ), $say . $why . ' Ask the hosting company to refuse every address that ends with error_log or debug.log.' )
				: $t::item( 'house-files-open', 'fix', 'Visitors can read a log of PHP errors: ' . count( $read ), $say . 'GuardNgin closes it with a rule in the file .htaccess, and tests the website after that.', GuardNgin_Logs::FIX );
		}
		if ( $list( 'grows' ) ) {
			$name  = key( $list( 'grows' ) );
			$out[] = $t::item( 'house-files-log', 'ask', 'PHP writes errors into the folders of WordPress: ' . count( $list( 'grows' ) ), $t::join( array_keys( $list( 'grows' ) ), 6 ) . '. The last one: ' . self::last_error( $name ) . ' Update the plugin or theme that is named there, or ask who made it. ' . ( isset( $open[ $name ] ) && ! $open[ $name ] ? 'Visitors cannot read the file. ' : '' ) . 'GuardNgin deletes it by itself when it has no new line for 30 days.' );
		}
		$large = 'GuardNgin cannot keep a copy of them in the database: they are larger than 5 MB, or the server does not take it. So they must be in a complete backup. ';
		$texts = array(
			'none'    => 'There is none yet. Make one: Settings > UpdraftPlus Backups > Backup Now.',
			'without' => 'The newest one has no files of WordPress itself, only UpdraftPlus Premium saves them. Ask the hosting company for a copy and then to delete the files. Or leave them, they do no harm.',
			'away'    => 'The newest one is not whole on the server any more, only in the remote storage. Ask the hosting company to delete the files. Or leave them, they do no harm.',
			'zip'     => 'PHP of this server cannot open zip files, so GuardNgin cannot look into the backup. Ask the hosting company to switch on the PHP module zip.',
			'other'   => 'The newest one does not hold the same file. Look in UpdraftPlus whether files are left out of the backup of WordPress core. Or leave the files, they do no harm.',
		);
		foreach ( $texts as $is => $text ) {
			if ( $list( $is ) ) {
				$out[] = $t::item( 'house-files-backup', 'ask', 'Leftover files that are not proven to be in a backup: ' . count( $list( $is ) ), $t::join( array_keys( $list( $is ) ), 6 ) . '. ' . $large . $text ) + ( 'none' === $is ? array( 'waits' => array( 'backup' => 0 ) ) : array() );
			}
		}
		// fix-160-wait: this step reads many files, so only when there is another backup than now.
		$next = $list( 'later' ) ? array( 'waits' => array( 'backup' => (int) GuardNgin_Backup_Known::last_complete() ) ) : array();
		$wait = array();
		foreach ( array( 'new' => 'its last line is younger than 30 days', 'large' => 'larger than GuardNgin can copy', 'later' => 'waits for the next complete backup', 'full' => 'waits until older copies are deleted', 'used' => '', 'named' => 'a PHP file here names it', 'unread' => 'not all PHP files could be read, so it is not known whether something uses it' ) as $is => $why ) {
			foreach ( $list( $is ) as $name => $say ) {
				$wait[] = $name . ' (' . ( $why ? $why : $say ) . ')';
			}
		}
		if ( $wait ) {
			$out[] = $t::item( 'house-files-wait', 'info', 'Leftover files that stay for now: ' . count( $wait ), $t::join( $wait, 6 ) . '. There is nothing to do.' ) + $next;
		}
		return $out;
	}

	/**
	 * Last error of PHP in a log. Other messages can hold anything, also a key, so their text is left out as in tell().
	 *
	 * @param string $name File.
	 * @return string
	 */
	private static function last_error( $name ) {
		$text   = GuardNgin_Tools::tail( ABSPATH . $name, self::END );
		$r      = GuardNgin_Errors_Known::messages( $text, 0 ); // Not one of a command on the server.
		if ( $r['php'] ) {
			return self::words( $r['php'] ) . ' (' . wp_date( 'Y-m-d', $r['time'] ) . ').';
		}
		return $r['n'] ? self::words( $r['text'] ) . '.' : 'it could not be read.';
	}

	/**
	 * Delete the files that the check found, one by one, and test the website.
	 *
	 * @param string        $fix   Fix.
	 * @param callable|null $files Gives name => sum of other files than those of the check.
	 * @return array ok, message.
	 */
	public static function delete( $fix = self::FIX, $files = null ) {
		if ( class_exists( 'GuardNgin_Lock', false ) && ! method_exists( 'GuardNgin_Lock', 'alone' ) ) {
			return self::delete_alone( $fix, $files ); // In the request that updates GuardNgin itself the lock of the version before is loaded.
		}
		return GuardNgin_Lock::alone(
			static function () use ( $fix, $files ) {
				return self::delete_alone( $fix, $files );
			},
			$fix === GuardNgin_Steps::going() ? array( 'half' => true ) + GuardNgin_Lock::busy_undo() : GuardNgin_Lock::busy()
		);
	}

	/** See delete(). The caller has the lock of GuardNgin_Lock::alone(). */
	private static function delete_alone( $fix, $files ) {
		return GuardNgin_Htaccess::work(
			$fix,
			static function () use ( $files ) {
				$todo = GuardNgin_Steps::step(
					'files',
					static function () use ( $files ) {
						if ( $files ) {
							return $files();
						}
						$kept = get_option( self::OPTION );
						return is_array( $kept ) && isset( $kept['time'], $kept['files'] ) && $kept['time'] > time() - self::DAYS * DAY_IN_SECONDS ? (array) $kept['files'] : array();
					}
				);
				if ( ! $todo ) {
					return array( 'ok' => false, 'message' => $files ? 'The file is not as it was any more, or there is another sign of a break-in now. Nothing was deleted.' : 'The check of these files is too old. It runs again in the next round. Nothing was deleted.', 'later' => 1 );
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
				foreach ( $gone as $name => $r ) {
					$text .= empty( $r['say'] ) ? '' : ' ' . $name . ': ' . $r['say'];
				}
				if ( true === GuardNgin_Htaccess::look( $was ) ) {
					GuardNgin_Steps::step(
						'done',
						static function () {
							return delete_option( self::OPEN );
						}
					);
					return array( 'ok' => true, 'message' => $text . ' The website answers as before.' ) + self::undo_with( $gone );
				}
				$back = GuardNgin_Steps::step(
					'back',
					static function () use ( $gone ) {
						return count( $gone ) - count( self::restore() );
					}
				);
				return array( 'ok' => false, 'message' => $text . ' The website does not answer as before. GuardNgin put ' . $back . ' of ' . count( $gone ) . ' files back. Look at the website now.', 'later' => true );
			}
		);
	}

	/**
	 * What History needs for Undo. A large file was only in the backup: it has none.
	 *
	 * @param array $gone Name => what drop() gave.
	 * @return array old and new, or empty.
	 */
	private static function undo_with( $gone ) {
		$files = array();
		foreach ( $gone as $name => $was ) {
			if ( $was['key'] ) {
				$files[ $name ] = array_diff_key( $was, array( 'ok' => 1, 'why' => 1, 'text' => 1, 'say' => 1 ) );
			}
		}
		return $files ? array( 'old' => array( 'files' => $files ), 'new' => array( 'files' => array() ) ) : array();
	}

	/**
	 * Delete one file. Everything is looked at again: hours can lie between the check and this.
	 *
	 * @param string $name File.
	 * @param string $sum  Its sum in the check.
	 * @return array ok, why, and for History text, say = what the log said, size, time, sum, mode, key, zip.
	 */
	private static function drop( $name, $sum ) {
		$no   = static function ( $why ) {
			return array( 'ok' => false, 'why' => $why );
		};
		$path = ABSPATH . $name;
		$note = self::note();
		clearstatcache( true, $path );
		if ( isset( $note[ $name ] ) && $note[ $name ]['sum'] === $sum && ! file_exists( $path ) && ! is_link( $path ) ) {
			// PHP was killed right after it went.
			return array( 'ok' => true, 'why' => '' ) + $note[ $name ];
		}
		$look = self::look( $name );
		if ( 'good' !== $look['is'] || $look['sum'] !== $sum ) {
			return $no( $look['why'] ? $look['why'] : 'changed since the check' );
		}
		$was = array( 'size' => $look['size'], 'time' => $look['time'], 'sum' => $sum, 'mode' => fileperms( $path ) & 0777, 'key' => '', 'zip' => '' );
		if ( GuardNgin_Copies::why_not( $path, $look['size'] ) ) {
			$backup     = self::backup();
			$was['zip'] = $backup['why'] ? '' : self::held( $name, $look, $backup['zips'] );
			if ( ! $was['zip'] ) {
				return $no( 'not in the newest complete backup' );
			}
		}
		$was['text'] = $name . ' (' . array( 'log' => 'log of PHP errors', 'random' => 'random data of OpenSSL', 'ini' => 'settings file of PHP' )[ self::kind( $name ) ] . ', ' . number_format( $look['size'] ) . ' bytes, of ' . wp_date( 'Y-m-d', $look['time'] ) . ( $was['zip'] ? ', in the backup ' . $was['zip'] : ', copy in the database' ) . ')';
		$was['say']  = 'log' === self::kind( $name ) ? self::tell( $name ) : '';
		$r = GuardNgin_Copies::delete(
			$name,
			$was,
			static function ( $key ) use ( $name, $note, &$was ) {
				// Before it goes: when PHP is killed now, or the next steps never come, finish() puts it back.
				$was['key'] = $key;
				GuardNgin_Steps::open( self::NOTE );
				update_option( self::OPEN, array( 'time' => GuardNgin_Htaccess::now(), 'files' => $note + array( $name => $was ) ), true );
				return isset( self::note()[ $name ] );
			},
			static function () use ( $note ) {
				$note ? update_option( self::OPEN, array( 'time' => GuardNgin_Htaccess::now(), 'files' => $note ), true ) : delete_option( self::OPEN );
			}
		);
		if ( '' !== $r ) {
			return $no( $r );
		}
		$say = array( 'ok' => true, 'by' => GuardNgin_Fixes::by(), 'message' => rtrim( 'Deleted ' . $was['text'] . '. ' . $was['say'] ) );
		if ( 'ini' === self::kind( $name ) ) {
			GuardNgin_Events::add( 'fix', GuardNgin_Old_Ini::FIX, 'info', 'An old settings file of PHP was deleted', $say ); // lane log
		} else {
			GuardNgin_Events::add( 'fix', self::FIX, 'info', 'A leftover file was deleted', $say );
		}
		return array( 'ok' => true, 'why' => '' ) + $was;
	}

	/**
	 * Files that are gone and not tested yet.
	 *
	 * @return array Name => see drop().
	 */
	private static function note() {
		$note = GuardNgin_Lock::fresh( self::OPEN );
		return is_array( $note ) && isset( $note['files'] ) && is_array( $note['files'] ) ? $note['files'] : array();
	}

	/**
	 * The test after a deletion did not come to its end: put the files back. In each request with an open note, so it is short.
	 */
	public static function finish() {
		$note = GuardNgin_Lock::fresh( self::OPEN );
		if ( GuardNgin_Site::readonly() || ( is_array( $note ) && isset( $note['time'] ) && ( $note['time'] > GuardNgin_Htaccess::now() - GuardNgin_Htaccess::WAIT || GuardNgin_Steps::holds( self::NOTE ) ) ) ) {
			return;
		}
		$lock = GuardNgin_Lock::take();
		if ( $lock ) {
			self::cancel();
			GuardNgin_Lock::give( $lock );
		}
	}

	/** Put the files back that are gone and not tested, and say so. The caller has the lock. */
	public static function cancel() {
		$n = count( self::note() );
		if ( ! $n ) {
			delete_option( self::OPEN );
			return;
		}
		GuardNgin_Events::own(
			static function () use ( $n ) {
				$left = self::restore();
				GuardNgin_Events::add( 'fix', self::FIX, 'info', 'Deleted leftover files were put back: ' . ( $n - count( $left ) ), array( 'ok' => ! $left, 'by' => 'automatic', 'message' => 'The test of the website did not come to its end.' . ( $left ? ' Not put back: ' . GuardNgin_Tools::join( $left, 6 ) . '. Their copy stays for 30 days.' : '' ) ) );
			},
			'fix ' . self::FIX
		);
	}

	/**
	 * Put all files of the note back.
	 *
	 * @return array Names of those for which it was not possible.
	 */
	private static function restore() {
		$left = array();
		foreach ( self::note() as $name => $was ) {
			if ( ! self::back( $name, $was ) ) {
				$left[] = $name;
			}
		}
		delete_option( self::OPEN );
		return $left;
	}

	/**
	 * Undo: the files come back from their copies.
	 *
	 * @param array $files Name => see drop().
	 * @return array ok, message, open = files that are not back although their copy is still there, as in $files.
	 */
	public static function undo( $files ) {
		if ( class_exists( 'GuardNgin_Lock', false ) && ! method_exists( 'GuardNgin_Lock', 'alone' ) ) {
			return self::undo_alone( $files ); // In the request that updates GuardNgin itself the lock of the version before is loaded.
		}
		return GuardNgin_Lock::alone(
			static function () use ( $files ) {
				return self::undo_alone( $files );
			},
			GuardNgin_Lock::busy_undo() + array( 'open' => $files )
		);
	}

	/** See undo(). The caller has the lock of GuardNgin_Lock::alone(). */
	private static function undo_alone( $files ) {
		$back = array();
		$open = array();
		$lost = array();
		foreach ( $files as $name => $was ) {
			if ( self::back( $name, $was ) ) {
				$back[] = $name;
			} elseif ( $was['key'] && GuardNgin_Copies::load( $was['key'] ) ) {
				$open[ $name ] = $was;
			} else {
				$lost[] = $name;
			}
		}
		$no  = $open ? ' Not put back: ' . GuardNgin_Tools::join( array_keys( $open ), 6 ) . '. There is another file with this name, or the server did not allow it. The copy stays until it is 30 days old: move the other file away and click Undo again.' : '';
		$no .= $lost ? ' Not put back: ' . GuardNgin_Tools::join( $lost, 6 ) . '. There is no copy of it any more, they are deleted after 30 days.' : '';
		return array( 'ok' => (bool) $back, 'message' => ( $back ? 'The files are back: ' . GuardNgin_Tools::join( $back, 6 ) . '.' : 'Nothing was put back.' ) . $no, 'open' => $open );
	}

	/**
	 * Put one file back from its copy or from the backup. Never over a file that is there again.
	 *
	 * @param string $name File.
	 * @param array  $was  See drop().
	 * @return bool Is the file there, as it was?
	 */
	private static function back( $name, $was ) {
		$path = ABSPATH . $name;
		clearstatcache( true, $path );
		if ( ! self::kind( $name ) || ! self::is_in_place( $name ) || realpath( dirname( $path ) ) !== realpath( ABSPATH ) . ( '.' === dirname( $name ) ? '' : '/' . dirname( $name ) ) ) {
			return false;
		}
		if ( file_exists( $path ) || is_link( $path ) ) {
			return is_file( $path ) && ! is_link( $path ) && hash_file( 'sha256', $path ) === $was['sum'];
		}
		$copy = $was['key'] ? GuardNgin_Copies::load( $was['key'] ) : null;
		$from = $was['zip'] ? self::entry( GuardNgin_Tools::updraft_dir() . '/' . $was['zip'], $name, $was['size'] ) : null;
		if ( ! $from && ( ! $copy || $copy['name'] !== $name || $copy['sum'] !== $was['sum'] ) ) {
			return false;
		}
		$to = @fopen( $path, 'xb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		if ( $to ) {
			$from ? stream_copy_to_stream( $from[1], $to ) : fwrite( $to, $copy['text'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			fclose( $to ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( $from ) {
			fclose( $from[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$from[0]->close();
		}
		if ( ! $to || hash_file( 'sha256', $path ) !== $was['sum'] ) {
			$to && unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return false;
		}
		chmod( $path, $was['mode'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		touch( $path, $was['time'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return true;
	}
}
