<?php
/**
 * Does the standard fit into the hosting account? One backup every two weeks, and the last 4 are kept, or 3, or 2 where there is less space: see
 * GuardNgin_Standard_Updraft. What is counted is the backup as it is after the change.
 *
 * Not even 2 fit, or nobody knows it: then GuardNgin changes nothing that makes more or larger backups, neither the schedule nor the number nor
 * the parts. Where it is sure that there is too little storage, a person here reads it. What makes fewer or smaller ones is set everywhere.
 *
 * What counts is the space that the hosting company gives to this account, not the disk of the server. Only the control panel knows it:
 * cPanel keeps the numbers in a small file in the account, and it has a command. Where both say nothing, our team says it once (wp guardngin
 * backup).
 *
 * All numbers are MB, as in cPanel.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-clock.php';
require_once __DIR__ . '/class-guardngin-backup-known.php';

/**
 * Class GuardNgin_Backup_Space
 */
class GuardNgin_Backup_Space {

	/**
	 * Option, not loaded with every page. time = of the last look, last = the newest complete backup at that look, broken = damaged backups
	 * in the list, from = who said the two numbers (file and cpanel = cPanel, quota, team), asked = of what time they are, sure = they are new
	 * enough to change the number of backups, quota = MB of the account (0 = no limit), used = MB in use, rest = the same without the backups
	 * that UpdraftPlus deletes one day, files and files_most = how many files the account has and may have (only kept, no point), limit = MB of
	 * the account in the file of cPanel when our team has said the numbers, set = MB of one backup as it is with all parts of the standard,
	 * larger = may parts that are not in it yet be switched on, fits = how many of them fit, 0 = not even
	 * LEAST, null = nobody knows. copies = so many are kept. why = more or larger backups may
	 * not come (full, large, blind, unknown). parts = what the space is used for. stop = a backup that did not start: time, need, free, moved =
	 * the last change in the folder of the backups before it.
	 */
	const OPTION = 'guardngin_backup_space';

	/** So many backups are kept, and not fewer than LEAST where there is less space. */
	const COPIES = 4;
	const LEAST  = 2;

	/** The account may be so full with them, in percent. cPanel itself warns at 90. */
	const MOST = 90;

	/** One backup in this time, as UpdraftPlus calls it: every two weeks. */
	const EVERY = 'fortnightly';

	/** The two halves of a backup: how many UpdraftPlus keeps => how often it makes one. */
	const HALVES = array(
		'updraft_retain'    => 'updraft_interval',
		'updraft_retain_db' => 'updraft_interval_database',
	);

	/** So old may the numbers be until GuardNgin looks again. */
	const AGAIN = WEEK_IN_SECONDS;

	/** And so old until somebody has to say them again. */
	const OLD = 90 * DAY_IN_SECONDS;

	/** The file of cPanel is older than this, or older than the last change in the folder of the backups: then only its limit counts. */
	const FRESH = 2 * DAY_IN_SECONDS;

	/** The file, in the home folder of the account. The name of the account comes after it. */
	const FILE = '/.cpanel/datastore/_Cpanel::Quota.pm__';

	/** Seconds for all questions together. */
	const WAIT = 6;

	/** When nobody knows the space: one backup that is larger than this can fill a usual account. */
	const LARGE = 2048;

	/** The same where somebody has set UpdraftPlus already, so that there are backups: only with smaller ones than this GuardNgin makes more of them. */
	const SMALL = 200;

	/** Seconds for measuring the files. */
	const MEASURE = 6;

	/** Who knows it, in this order. The first one with its whole path: PHP often does not know where programs are. */
	const ASK = array( '/usr/local/cpanel/bin/uapi --output=json Quota get_quota_info', 'uapi --output=json Quota get_quota_info', 'quota -w' );

	/** lane whole: so many backups in which files or parts are missing get a place of their own, beside the good ones. */
	const LOST = 2;

	/** A reason that is over soon, so nobody has to read it. */
	const NOW = 'UpdraftPlus is making a backup at the moment. GuardNgin sets this in the next night.';

	/** For tests: function( command, until ) that gives the answer of a program. @var callable|null */
	public static $run = null;

	/** For tests: free MB on the disk of the server. @var int|null */
	public static $free = null;

	/** For tests: the folder of WordPress, and the folder that holds the home folders of all accounts. @var string[]|null */
	public static $home = null;

	/** The folder of the backups was changed then, before UpdraftPlus began with its log. Null = nobody has looked. @var int|null */
	private static $began = null;

	/** What a run that may not save anything has found. @var array|null */
	private static $memory = null;

	// ---------------------------------------------------------------- The rule.

	/**
	 * How many copies fit? One more is counted: the new one is made before the oldest one goes.
	 *
	 * @param int      $quota MB of the account, 0 = no limit.
	 * @param int      $rest  MB in use without the backups.
	 * @param int      $set   MB of one backup.
	 * @param int      $have  MB of the backups that are there already.
	 * @param int|null $free  Free MB on the disk of the server. It says nothing about the account, but what is not there cannot be used.
	 * @param bool     $here  Do the backups stay on this server? Else only the one that is being made needs space here.
	 * @return int COPIES to LEAST. 0 = not even LEAST.
	 */
	public static function fits( $quota, $rest, $set, $have = 0, $free = null, $here = true ) {
		for ( $n = self::COPIES; $n >= self::LEAST; $n-- ) {
			$all = self::all( $n, $set, $here );
			if ( ( ! $quota || 100 * ( $rest + $all ) <= self::MOST * $quota ) && ( null === $free || 100 * max( 0, $all - ( $here ? $have : 0 ) ) <= 90 * $free ) ) {
				return $n;
			}
		}
		return 0;
	}

	/**
	 * MB of all copies, with the one that is being made.
	 *
	 * @param int  $n    Copies.
	 * @param int  $set  See fits().
	 * @param bool $here See fits().
	 * @return int
	 */
	private static function all( $n, $set, $here ) {
		return $here ? ( $n + 1 ) * $set : $set;
	}

	// ---------------------------------------------------------------- How often.

	/**
	 * Is this schedule at least as good as the standard, one every two weeks?
	 *
	 * @param string $every Schedule, as UpdraftPlus calls it.
	 * @return bool
	 */
	public static function often( $every ) {
		$is = self::every( $every );
		return $is > 0 && $is <= 2 * WEEK_IN_SECONDS;
	}

	/**
	 * The schedule that is right for one half: every two weeks, whoever has set another one. With the same schedule files and database come into
	 * one backup. Only one that is rarer stays where there is not even space for LEAST copies.
	 *
	 * @param string $name Setting, one of HALVES.
	 * @return string
	 */
	public static function want( $name ) {
		$is = (string) get_option( $name, 'manual' );
		return self::is_full() && ! self::often( $is ) ? $is : self::EVERY;
	}

	/**
	 * May more or larger backups not come, because they do not fit, or nobody knows it?
	 *
	 * @return bool
	 */
	public static function is_full() {
		return '' !== self::state()['why'];
	}

	/**
	 * Do files and database have different schedules?
	 *
	 * @return bool
	 */
	private static function apart() {
		return (string) get_option( 'updraft_interval', 'manual' ) !== (string) get_option( 'updraft_interval_database', 'manual' );
	}

	/**
	 * With two different schedules: has this set only the files, or only the database, and nothing of that is missing? It belongs to another one
	 * and is no damaged backup. UpdraftPlus counts and deletes each half for itself.
	 *
	 * @param array $set See GuardNgin_Backup_Known::one().
	 * @return bool
	 */
	public static function half( $set ) {
		$files = $set['parts'] - 1;
		return self::apart() && ! $set['wrong'] && false === strpos( $set['why'], ' file ' )
			&& ( 'db missing' === $set['why'] || ( substr_count( $set['why'], ' missing' ) === $files && false === strpos( $set['why'], 'db missing' ) ) );
	}

	/**
	 * A schedule as people call it.
	 *
	 * @param string $every Schedule, empty = it has no timer.
	 * @return string
	 */
	public static function name( $every ) {
		$own = array(
			''       => 'set, but without a timer',
			'manual' => 'never by itself',
			self::EVERY => 'every two weeks',
		);
		return isset( $own[ $every ] ) ? $own[ $every ] : ( in_array( $every, array( 'daily', 'weekly', 'monthly' ), true ) || ! isset( wp_get_schedules()[ $every ] ) ? $every : self::called( $every ) );
	}

	/**
	 * A schedule in words, for a sentence.
	 *
	 * @param string $every Schedule.
	 * @return string
	 */
	public static function called( $every ) {
		$hours = self::every( $every ) / HOUR_IN_SECONDS;
		if ( in_array( (int) $hours, array( 168, 336 ), true ) ) {
			return 168 === (int) $hours ? 'every week' : 'every two weeks';
		}
		$days = $hours / 24;
		$one  = $days >= 1 ? array( 'day', round( $days, 1 ) ) : array( 'hour', round( $hours, 1 ) );
		return 'every ' . ( 1.0 === (float) $one[1] ? $one[0] : $one[1] . ' ' . $one[0] . 's' );
	}

	// ---------------------------------------------------------------- Who knows the space.

	/**
	 * Ask how much space the account has, and how much is in use. First the file of cPanel, then the programs: for a normal account they often
	 * do not work.
	 *
	 * @param int|null $moved Time, see moved(). Null = ask now.
	 * @param bool     $all   Also the programs: that can take some seconds.
	 * @return array|null from, quota (0 = no limit), used. From the file also asked, files, files_most, and old = see FRESH. Null = no answer.
	 */
	public static function account( $moved = null, $all = true ) {
		$file = self::file();
		if ( $file ) {
			$file['old'] = $file['asked'] <= max( time() - self::FRESH, null === $moved ? self::moved() : $moved );
		}
		if ( $file && ! $file['old'] ) {
			return $file;
		}
		$until = microtime( true ) + self::WAIT;
		foreach ( $all ? self::ASK : array() as $command ) {
			$text = (string) self::command( $command, $until );
			$is   = self::possible( 0 === strpos( $command, 'quota' ) ? self::quota( $text ) : self::cpanel( $text ) );
			if ( $is ) {
				return $is;
			}
		}
		return $file;
	}

	/**
	 * When did the folder of the backups change for the last time? Its own time says when a file came or went, also when UpdraftPlus has deleted the
	 * oldest backup at the end of a new one, or when a person has. Numbers from before that say nothing about now.
	 *
	 * @param bool $all False = only the newest file of a backup, not a log and not what was deleted.
	 * @return int Time. 0 = there is no such folder.
	 */
	private static function moved( $all = true ) {
		$dir  = GuardNgin_Tools::updraft_dir();
		$last = 0;
		clearstatcache();
		foreach ( array_merge( array( '.' ), GuardNgin_Sight::names( $dir ) ) as $name ) {
			$is   = $all || 0 === strpos( $name, 'backup_' ) ? GuardNgin_Sight::stat( $dir . '/' . $name ) : null;
			$last = max( $last, $is ? $is['mtime'] : 0 );
		}
		return $last;
	}

	/**
	 * Can these numbers be true? The files of the backups lie in this account. When they alone have more than what is in use, or more than the
	 * account may have, then the numbers are not MB of this account but something else, such as KB.
	 *
	 * @param array|null $is See account().
	 * @return array|null The same, null = no.
	 */
	private static function possible( $is ) {
		if ( ! $is ) {
			return null;
		}
		$dir = GuardNgin_Tools::updraft_dir();
		$me  = GuardNgin_Sight::ask( 'fileowner', ABSPATH );
		$all = 0;
		$old = 0;
		foreach ( GuardNgin_Sight::names( $dir ) as $name ) {
			$file = 0 === strpos( $name, 'backup_' ) ? GuardNgin_Sight::stat( $dir . '/' . $name ) : null;
			if ( $file && $file['uid'] === $me ) { // A file of somebody else does not count for the account.
				$all += $file['size'];
				$old += ! isset( $is['asked'] ) || $file['mtime'] <= $is['asked'] ? $file['size'] : 0; // It was there already.
			}
		}
		return $is['used'] < (int) ( $old / MB_IN_BYTES ) || ( $is['quota'] && $is['quota'] < (int) ( $all / MB_IN_BYTES ) ) ? null : $is;
	}

	/**
	 * The numbers that cPanel keeps in a small file in the account: what its page "Disk Usage" shows. Nothing else in that folder is opened.
	 * It lies in the home folder of the account. That is the last folder above WordPress with the same owner. The same file in a folder below it is a
	 * copy from somewhere else, and nobody reads it.
	 *
	 * @return array|null See account(), without old.
	 */
	private static function file() {
		return GuardNgin_Sight::aside(
			static function () {
				$t   = 'GuardNgin_Sight';
				$dir = untrailingslashit( wp_normalize_path( self::$home ? self::$home[0] : ABSPATH ) );
				$me  = $t::ask( 'fileowner', $dir );
				for ( $n = 0; $n < 8; $n++ ) {
					$above = dirname( $dir );
					$owner = self::$home && $above === self::$home[1] ? -1 : $t::ask( 'fileowner', $above );
					if ( ! is_int( $me ) || ! is_int( $owner ) || $above === $dir ) {
						return null; // PHP may not look there, so nobody knows where the account ends.
					}
					if ( $owner !== $me ) {
						break;
					}
					$dir = $above;
				}
				if ( ! $n || 8 === $n ) {
					return null;
				}
				$file = $dir . self::FILE . basename( $dir );
				if ( ! $t::stat( $file ) ) {
					// The folder has another name than the account.
					$all  = $t::glob( $dir . self::FILE . '*' );
					$file = 1 === count( $all ) ? $all[0] : '';
				}
				$is = '' === $file ? null : $t::stat( $file );
				// A file, not a link, and as small as the one of cPanel.
				return $is && 0100000 === ( $is['mode'] & 0170000 ) && $is['uid'] === $me && $is['size'] <= KB_IN_BYTES ? self::possible( self::noted( $t::text( $file, KB_IN_BYTES ), $is['mtime'] ) ) : null;
			}
		);
	}

	/**
	 * Read it: used, limit and left in bytes, then the same three for the number of files.
	 *
	 * @param string $text JSON.
	 * @param int    $time cPanel wrote it then.
	 * @return array|null See file().
	 */
	private static function noted( $text, $time ) {
		$all  = json_decode( $text, true );
		$all  = ( isset( $all['data'] ) && is_array( $all['data'] ) ? $all['data'] : array() ) + array_fill( 0, 6, null );
		$used = $all[0];
		$most = $all[1];
		$left = $all[2];
		$age  = time() - $time;
		if ( ! is_int( $used ) || $used <= 0 || $age > self::OLD || $age < -DAY_IN_SECONDS ) {
			return null;
		}
		if ( ! $most ) {
			// No limit. Something else there than nothing, and nobody knows what the numbers mean.
			if ( ! in_array( $most, array( null, 0 ), true ) || ! in_array( $left, array( null, 0 ), true ) ) {
				return null;
			}
		} elseif ( ! is_int( $most ) || ! is_int( $left ) || $most < MB_IN_BYTES || ( abs( $used + $left - $most ) > $most / 100 && ( $left > 0 || $used < $most ) ) ) {
			return null; // The three do not fit together. Only when more is in use than allowed, "left" can be 0.
		}
		return array(
			'from'       => 'file',
			'quota'      => (int) floor( $most / MB_IN_BYTES ),
			'used'       => (int) ceil( $used / MB_IN_BYTES ),
			'asked'      => $time,
			'files'      => is_int( $all[3] ) ? $all[3] : null,
			'files_most' => is_int( $all[4] ) && $all[4] ? $all[4] : null,
		);
	}

	/**
	 * The answer of cPanel.
	 *
	 * @param string $text JSON, perhaps with a warning before it.
	 * @return array|null
	 */
	private static function cpanel( $text ) {
		$all  = json_decode( (string) strstr( $text, '{' ), true );
		$all  = isset( $all['result'] ) && is_array( $all['result'] ) ? $all['result'] : $all;
		$data = isset( $all['data'] ) && is_array( $all['data'] ) ? $all['data'] : array();
		if ( ! isset( $data['megabyte_limit'], $data['megabytes_used'] ) || ! is_numeric( $data['megabyte_limit'] ) || ! is_numeric( $data['megabytes_used'] ) ) {
			return null;
		}
		return array( 'from' => 'cpanel', 'quota' => (int) floor( $data['megabyte_limit'] ), 'used' => (int) ceil( $data['megabytes_used'] ) );
	}

	/**
	 * The answer of the program quota: a table in KB, one line for each disk. Of two disks the one with more on it is the one with the
	 * website. Without a limit it says nothing that helps: the limit can be somewhere else.
	 *
	 * @param string $text Table.
	 * @return array|null
	 */
	private static function quota( $text ) {
		$out = null;
		preg_match_all( '~^\s*(?:/\S+)?\s+(\d+)\*?\s+(\d+)\s+(\d+)\s~m', $text, $all, PREG_SET_ORDER );
		foreach ( $all as $m ) {
			$limit = (int) $m[3] ? (int) $m[3] : (int) $m[2];
			$used  = (int) ceil( $m[1] / 1024 );
			if ( $limit && ( ! $out || $used > $out['used'] ) ) {
				$out = array( 'from' => 'quota', 'quota' => (int) floor( $limit / 1024 ), 'used' => $used );
			}
		}
		return $out;
	}

	/**
	 * Start a program and read its answer. It never gets anything from a visitor, and it is stopped when it takes too long.
	 *
	 * @param string $command One of ASK.
	 * @param float  $until   Time.
	 * @return string|null Null = not allowed, not there, or too slow.
	 */
	private static function command( $command, $until ) {
		if ( self::$run ) {
			return call_user_func( self::$run, $command, $until );
		}
		$left = $until - microtime( true );
		if ( $left <= 0 ) {
			return null;
		}
		$can = static function ( ...$names ) {
			// A hosting company may switch them off. That is no fault of this website, so it is not noted as one.
			return GuardNgin_Sight::aside(
				static function () use ( $names ) {
					return GuardNgin_Sight::can( ...$names );
				}
			);
		};
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions, WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- there is no other way to this number.
		if ( $can( 'proc_open', 'proc_close', 'proc_terminate', 'stream_select', 'stream_set_blocking', 'fread' ) ) {
			// "exec" in the shell: the program takes its place, so it is the program that is stopped and not only the shell.
			$p = @proc_open( 'exec ' . $command, array( array( 'file', '/dev/null', 'r' ), array( 'pipe', 'w' ), array( 'file', '/dev/null', 'w' ) ), $pipes );
			if ( ! is_resource( $p ) ) {
				return null;
			}
			stream_set_blocking( $pipes[1], false );
			$text = '';
			$late = false;
			while ( ! feof( $pipes[1] ) ) {
				$left = $until - microtime( true );
				if ( $left <= 0 || strlen( $text ) > MB_IN_BYTES ) {
					$late = true;
					proc_terminate( $p, 9 );
					break;
				}
				$read = array( $pipes[1] );
				$none = null;
				@stream_select( $read, $none, $none, 0, (int) min( 200000, 1000000 * $left ) );
				$text .= (string) fread( $pipes[1], 65536 );
			}
			fclose( $pipes[1] );
			proc_close( $p );
			return $late || '' === $text ? null : $text;
		}
		if ( $can( 'exec' ) ) {
			@exec( 'timeout ' . max( 1, (int) $left ) . ' ' . $command . ' </dev/null 2>/dev/null', $lines );
			return $lines ? implode( "\n", $lines ) . "\n" : null;
		}
		if ( $can( 'shell_exec' ) ) {
			$text = @shell_exec( 'timeout ' . max( 1, (int) $left ) . ' ' . $command . ' </dev/null 2>/dev/null' );
			return is_string( $text ) && '' !== $text ? $text : null;
		}
		// phpcs:enable
		return null;
	}

	/**
	 * Free space on the disk of the server.
	 *
	 * @return int|null MB. Null = nobody knows.
	 */
	private static function free() {
		if ( null !== self::$free ) {
			return self::$free;
		}
		$free = GuardNgin_Sight::aside(
			static function () {
				return GuardNgin_Sight::can( 'disk_free_space' ) ? GuardNgin_Sight::ask( 'disk_free_space', WP_CONTENT_DIR ) : null;
			}
		);
		return $free ? (int) ( $free / MB_IN_BYTES ) : null;
	}

	/**
	 * Our team has looked in the control panel.
	 *
	 * @param string $quota MB of the account, 0 = no limit.
	 * @param string $used  MB in use.
	 * @return array ok, message.
	 */
	public static function team( $quota, $used ) {
		$no = static function ( $why ) {
			return array( 'ok' => false, 'message' => $why . ' Nothing was noted.' );
		};
		if ( ! preg_match( '~^\d{1,9}$~D', (string) $quota ) || ! preg_match( '~^\d{1,9}$~D', (string) $used ) || ! (int) $used ) {
			return $no( 'Two whole numbers in MB are needed together: what the hosting account has (0 = no limit), and what is in use now.' );
		}
		if ( (int) $quota && (int) $used > (int) $quota ) {
			return $no( 'More is in use than the account has. Are the two numbers the wrong way round?' );
		}
		if ( ! self::look( array( 'from' => 'team', 'quota' => (int) $quota, 'used' => (int) $used ) ) ) {
			return $no( 'GuardNgin cannot see how large the files of the backups are at the moment, so the numbers say nothing.' );
		}
		$fit = self::state()['fits'];
		$say = 'the hosting account has ' . ( (int) $quota ? self::mb( $quota ) : 'no limit' ) . ', and ' . self::mb( $used ) . ' are in use. ' . ( $fit ? 'There is space for ' . $fit . ' backups.' : 'There is not enough space for ' . self::LEAST . ' backups.' );
		GuardNgin_Events::add( 'user', 'backup-account', 'info', 'Somebody told GuardNgin how much space there is: ' . $say );
		return array( 'ok' => true, 'message' => 'Noted: ' . $say . ' GuardNgin asks again in ' . self::OLD / DAY_IN_SECONDS . ' days.' );
	}

	/**
	 * The same from the page: one line, as it stands in cPanel.
	 *
	 * @param string $text Such as "3.85 GB / 10 GB" or "3.85 GB / 10 GB (38.5%)".
	 * @return array ok, message.
	 */
	public static function said( $text ) {
		$one = '(\d{1,9}(?:\.\d+)?)\s*([MGT])i?B';
		if ( ! preg_match( '~^\s*' . $one . '\s*/\s*(?:' . $one . '|\x{221E}|unlimited)\s*(?:\([\d.]+\s*%\))?\s*$~iuD', (string) preg_replace( '~,(?=\d{3}(?!\d))~', '', $text ), $m ) ) {
			return array( 'ok' => false, 'message' => 'GuardNgin cannot read this. Write it as it stands in cPanel, first what is in use, then what the account has. For example: 3.85 GB / 10 GB. Nothing was noted.' );
		}
		$mb = static function ( $number, $unit ) {
			return $number * 1024 ** (int) strpos( 'MGT', strtoupper( $unit ) );
		};
		return self::team( isset( $m[3] ) ? (string) (int) floor( $mb( $m[3], $m[4] ) ) : '0', (string) (int) ceil( $mb( $m[1], $m[2] ) ) );
	}

	// ---------------------------------------------------------------- Look.

	/**
	 * What is known.
	 *
	 * @return array See OPTION.
	 */
	public static function state() {
		$s = null === self::$memory ? get_option( self::OPTION ) : self::$memory;
		$s = is_array( $s ) ? $s : array();
		if ( ! isset( $s['copies'] ) ) {
			$s['time'] = 0; // Counted with the rule of a version before 1.7.2.1: what did not fit then can fit now. The next check counts again.
		}
		return $s + array( 'time' => 0, 'last' => 0, 'broken' => 0, 'from' => '', 'asked' => 0, 'sure' => true, 'quota' => null, 'used' => null, 'rest' => null, 'files' => null, 'files_most' => null, 'limit' => null, 'set' => null, 'larger' => false, 'fits' => null, 'copies' => self::COPIES, 'why' => '', 'parts' => array(), 'stop' => array() );
	}

	/**
	 * The numbers for a person of our team. All sizes in MB.
	 *
	 * @return array Name => value. Null = nobody knows.
	 */
	public static function numbers() {
		$s     = self::state();
		$known = null !== $s['quota'];
		$keep  = self::number();
		return array(
			'time'            => $s['time'] ? wp_date( 'Y-m-d H:i', $s['time'] ) : null,
			'from'            => $known ? $s['from'] : 'nobody knows',
			'numbers_of'      => $known ? wp_date( 'Y-m-d H:i', $s['asked'] ) : null,
			'folder_changed'  => self::moved() ? wp_date( 'Y-m-d H:i', self::moved() ) : null,
			'sure'            => $known && $s['sure'],
			'space'           => $s['quota'],
			'used'            => $known ? $s['used'] : null,
			'without_backups' => $known ? $s['rest'] : null,
			'files'           => $known ? $s['files'] : null,
			'files_most'      => $known ? $s['files_most'] : null,
			'one_backup'      => $s['set'],
			'fit'             => $s['fits'],
			'schedule'        => array( 'files' => get_option( 'updraft_interval', null ), 'database' => get_option( 'updraft_interval_database', null ) ),
			'kept_now'        => array( 'files' => get_option( 'updraft_retain', null ), 'database' => get_option( 'updraft_retain_db', null ) ),
			'guardngin_wants' => $s['time'] ? array( 'files' => $keep['updraft_retain'], 'database' => $keep['updraft_retain_db'] ) : null,
		);
	}

	/**
	 * Keep it.
	 *
	 * @param array $new Parts that are new.
	 */
	private static function save( $new ) {
		$new += self::state();
		if ( GuardNgin_Site::readonly() ) {
			self::$memory = $new;
			return;
		}
		self::$memory = null;
		update_option( self::OPTION, $new, false );
	}

	/**
	 * The next check looks again: space was made.
	 */
	public static function again() {
		self::save( array( 'time' => 0 ) );
	}

	/**
	 * Look whether all copies still fit: once a week, and after each finished backup. Only in a check, never in the page of a
	 * visitor.
	 *
	 * @param array|null $team What our team says, see account().
	 * @param bool       $now  Also when the last look was not long ago.
	 * @return bool False = nobody can see the backups now.
	 */
	public static function look( $team = null, $now = false ) {
		$s    = self::state();
		$sets = GuardNgin_Backup_Known::sets();
		$good = array_filter( wp_list_pluck( $sets, 'complete' ) );
		$last = $good ? max( array_keys( $good ) ) : 0;
		$bad  = count( array_filter( wp_list_pluck( $sets, 'wrong' ) ) );
		// lane whole: those in which files or whole parts are missing too, but not without end. On a slow server every new one can be like that, and they would fill
		// the account. The last good one stays anyway, see GuardNgin_Backup_New::hold().
		$bad += min( self::LOST, count( array_filter( $sets, static function ( $set ) {
			return ! $set['wrong'] && ! $set['complete'] && ! self::half( $set );
		} ) ) );
		// The numbers were old: every night, until cPanel has written new ones.
		if ( ! $team && ! $now && $s['time'] > time() - ( $s['sure'] ? self::AGAIN : DAY_IN_SECONDS / 2 ) && $s['last'] === $last && $s['broken'] === $bad ) {
			return true;
		}
		if ( array_filter( wp_list_pluck( $sets, 'dark' ) ) || ( ! $team && $s['time'] && GuardNgin_Backup_New::is_running() ) ) {
			$now && self::save( array( 'last' => -1 ) ); // The next check tries it again.
			return false; // Nobody can see the files, or UpdraftPlus is writing new ones: their size says nothing now.
		}
		$is   = $team ? $team : self::account();
		$here = self::here( $sets );
		if ( $team ) {
			$file       = self::file();
			$s['limit'] = $file ? $file['quota'] : null;
		} elseif ( $is && ! empty( $is['old'] ) && 'team' === $s['from'] && ( $is['asked'] <= $s['asked'] || $is['quota'] === $s['limit'] ) ) {
			$is = null; // Our team has looked later, or cPanel still has the limit of that day.
		}
		// Without an answer today the numbers from before count, but they are old. What our team says counts for 90 days.
		$s['sure'] = $is ? empty( $is['old'] ) : 'team' === $s['from'];
		if ( $is && ! $s['sure'] && null !== $s['quota'] && $s['asked'] > time() - self::OLD ) {
			// Only the limit counts. What was in use at the last look with new numbers is better than an old number.
			if ( $is['asked'] > $s['asked'] ) {
				$s['quota'] = $is['quota'];
				$s['from']  = $is['from'];
			}
		} elseif ( $is ) {
			// Of an old number only the backups go off that were there already.
			$s['rest'] = max( 0, $is['used'] - ( $s['sure'] ? $here : self::here( $sets, $is['asked'] ) ) );
			unset( $is['old'] );
			$s = $is + array( 'asked' => time(), 'files' => null, 'files_most' => null ) + $s;
		} elseif ( $s['asked'] < time() - self::OLD || ! self::possible( $s ) ) {
			$s['quota'] = null; // Too old to count with, or noted before there was a backup to compare with. The day stays, for the words.
		}
		$s['sure'] = $s['sure'] || null === $s['quota'];
		$big      = self::big( array_intersect_key( $sets, $good ) );
		$off      = GuardNgin_Standard_Updraft::off();
		$known    = null !== $s['quota'];
		$base     = null;
		$web      = null;
		if ( ! $big || $off ) {
			$web  = self::files();
			$base = self::database();
		}
		$all = null === $web || null === $base ? null : $web + $base;
		if ( ! $big ) {
			// A backup is never larger than everything together.
			$big = $known ? ( null === $all ? $s['used'] : min( $all, $s['used'] ) ) : $all;
		}
		// What the standard adds to it. Counted before it is switched on. Not measured = it is not switched on.
		$set         = '' !== (string) get_option( 'updraft_retain', '' ); // Somebody has set UpdraftPlus already, or GuardNgin has.
		$with        = null !== $big && $off && null !== $all ? max( $big, $all ) : $big;
		$s['larger'] = null !== $big && ( ! $off || null !== $all ) && ( $known || ! $set || $with <= self::SMALL );
		$big         = $s['larger'] ? $with : $big;
		$free        = self::free();
		$s['broken'] = $bad;
		$s['set']    = $big;
		$fits        = null === $big ? self::COPIES : self::fits( $known ? $s['quota'] : 0, $known ? $s['rest'] : 0, $big, $here, $free, self::stay() );
		$s['fits']   = $known ? $fits : null;
		$s['copies'] = $fits ? $fits : self::LEAST;
		// Nobody knows the account: then only what is surely too much.
		$s['why'] = '';
		if ( ! $known && null === $big ) {
			$s['why'] = 'blind';
		} elseif ( ! $known && $big > self::LARGE ) {
			$s['why'] = 'large';
		} elseif ( ! $fits ) {
			$s['why'] = 'full';
		} elseif ( ! $known && $set && $big > self::SMALL && min( self::raw() ) < self::COPIES ) {
			$s['why'] = 'unknown';
		}
		$s['parts'] = array();
		if ( $known && $s['fits'] < self::COPIES ) {
			$web        = null === $web ? self::files() : $web;
			$base       = null === $base ? self::database() : $base;
			$old        = GuardNgin_Backup_Old::size();
			$s['parts'] = array( 'backups' => $here, 'old' => $old, 'site' => null === $web || null === $base ? null : min( $web + $base, max( 0, $s['rest'] - $old ) ) );
		}
		self::save( array( 'time' => time(), 'last' => $last ) + $s );
		return true;
	}

	/**
	 * How many UpdraftPlus is told to keep now.
	 *
	 * @return int[] One of HALVES => number. For the database it takes the number of the files when it has none.
	 */
	private static function raw() {
		$files = (int) get_option( 'updraft_retain', 0 );
		return array( 'updraft_retain' => $files, 'updraft_retain_db' => (int) get_option( 'updraft_retain_db', $files ) );
	}

	/**
	 * The backups that take space now and go away by themselves one day. Not one that is damaged, that a person keeps for ever, or that was
	 * brought here from another place: UpdraftPlus does not delete these, or later than the others. See also half().
	 *
	 * @param array $sets  See GuardNgin_Backup_Known::sets().
	 * @param int   $until Only files that are not newer than this. 0 = all.
	 * @return int MB.
	 */
	private static function here( $sets, $until = 0 ) {
		$list = (array) get_option( 'updraft_backup_history', array() );
		$mine = get_option( GuardNgin_Backup_New::STATE );
		$mine = array_merge( isset( $mine['keep'] ) ? (array) $mine['keep'] : array(), GuardNgin_Backup_Smaller::kept() ); // Marked by GuardNgin, for some days only.
		$dir  = GuardNgin_Tools::updraft_dir();
		$sum  = 0;
		foreach ( $sets as $time => $set ) {
			$b = isset( $list[ $time ] ) ? (array) $list[ $time ] : array();
			if ( ( ! $set['complete'] && ! self::half( $set ) ) || ( ! empty( $b['always_keep'] ) && ! in_array( $time, $mine, true ) ) || ( isset( $b['native'] ) && ! $b['native'] ) ) {
				continue;
			}
			foreach ( GuardNgin_Backup_Look::files( $b ) as $file ) {
				$file = $dir . '/' . $file[1];
				$sum += GuardNgin_Sight::is_file( $file ) && ( ! $until || GuardNgin_Sight::ask( 'filemtime', $file ) <= $until ) ? (int) GuardNgin_Sight::ask( 'filesize', $file ) : 0;
			}
		}
		return (int) round( $sum / MB_IN_BYTES );
	}

	/**
	 * Do the backups stay on this server?
	 *
	 * @return bool
	 */
	private static function stay() {
		return ! self::far() || ! get_option( 'updraft_delete_local', 1 );
	}

	/**
	 * Does UpdraftPlus send the backups to another place?
	 *
	 * @param bool $sure An email does not count: a large one often never arrives.
	 * @return bool
	 */
	public static function far( $sure = true ) {
		return (bool) array_diff( array_filter( (array) get_option( 'updraft_service', array() ), 'is_string' ), $sure ? array( 'none', 'email', '' ) : array( 'none', '' ) );
	}

	/**
	 * How large is one backup? The largest of the last three: the next one can be larger than the last one.
	 *
	 * @param array $good Complete ones, the newest first.
	 * @return int|null MB. Null = there is none.
	 */
	private static function big( $good ) {
		$size = array();
		foreach ( array_slice( $good, 0, 3, true ) as $time => $set ) {
			$size[] = self::whole( $time, $set );
		}
		return $size ? (int) ceil( max( $size ) / MB_IN_BYTES ) : null;
	}

	/**
	 * Size of one backup with everything in it, also what a complete one does not need, such as WordPress itself.
	 *
	 * @param int   $time Time.
	 * @param array $set  See GuardNgin_Backup_Known::one().
	 * @return int Bytes.
	 */
	private static function whole( $time, $set ) {
		$list = (array) get_option( 'updraft_backup_history', array() );
		return max( $set['size'], isset( $list[ $time ] ) ? array_sum( GuardNgin_Backup_Smaller::sizes( (array) $list[ $time ] ) ) : 0 );
	}

	/**
	 * Size of the files that go into a backup. A compressed set is smaller, but pictures hardly get smaller.
	 *
	 * @return int|null MB. Null = not measured in time, or a folder cannot be read.
	 */
	private static function files() {
		$until = microtime( true ) + self::MEASURE;
		$sum   = 0;
		$more  = (bool) GuardNgin_Standard_Updraft::strange();
		$top   = wp_normalize_path( WP_CONTENT_DIR );
		$skip  = array( wp_normalize_path( GuardNgin_Tools::updraft_dir() ) );
		try {
			$all = new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( WP_CONTENT_DIR, FilesystemIterator::SKIP_DOTS ),
				static function ( $f ) use ( $skip, $top, $more ) {
					$name = wp_normalize_path( $f->getPathname() );
					return ! $f->isLink() && ! in_array( $name, $skip, true ) && ! ( dirname( $name ) === $top && GuardNgin_Standard_Updraft::is_out( basename( $name ), $more ) );
				}
			);
			foreach ( new RecursiveIteratorIterator( $all, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD ) as $f ) {
				$sum += $f->isFile() ? (int) $f->getSize() : 0;
				if ( microtime( true ) > $until ) {
					return $sum > self::LARGE * MB_IN_BYTES ? (int) ceil( $sum / MB_IN_BYTES ) : null; // So many MB say enough.
				}
			}
		} catch ( Exception $e ) {
			return null;
		}
		return (int) ceil( $sum / MB_IN_BYTES );
	}

	/**
	 * Size of the tables of this website, with their indexes. In a backup they are smaller; it is better to count too much here.
	 *
	 * @return int|null MB. Null = no answer.
	 */
	private static function database() {
		global $wpdb;
		$is = $wpdb->get_var( $wpdb->prepare( 'SELECT SUM( DATA_LENGTH + INDEX_LENGTH ) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
		return is_numeric( $is ) && $is > 0 ? (int) ceil( $is / MB_IN_BYTES ) : null;
	}

	// ---------------------------------------------------------------- What UpdraftPlus is told.

	/**
	 * What UpdraftPlus is told for so many good ones. Never fewer than now where the backups go to another place: the copies there belong to
	 * whoever has set it, and UpdraftPlus deletes them too. It counts a damaged or unfinished one like a good one, so it gets one more for each of them.
	 *
	 * @return string[] One of HALVES => number. Empty = it has none, and it gets none.
	 */
	private static function number() {
		$s    = self::state();
		$want = $s['copies'] + $s['broken'];
		$hold = GuardNgin_Backup_New::is_last_bad(); // lane whole: the older ones are the only good ones, so no fewer now.
		$hold = $hold || self::far();
		$out  = array();
		foreach ( self::raw() as $name => $is ) {
			if ( $s['why'] && $is <= $want ) {
				$out[ $name ] = (string) get_option( $name, '' ); // Not one more of them.
			} else {
				$out[ $name ] = (string) ( $hold ? max( $want, $is ) : $want );
			}
		}
		return $out;
	}

	/**
	 * What GuardNgin_Standard_Updraft may do.
	 *
	 * @return array number = what UpdraftPlus is told, for each of HALVES. leave = why GuardNgin changes nothing (empty = it does), full = see
	 *               is_full(), larger = may parts that are off be switched on?
	 */
	public static function plan() {
		self::state()['time'] || self::look();
		$leave = '';
		if ( self::other() ) {
			$leave = 'Another plugin for backups is on too: ' . self::other() . '. So GuardNgin changes nothing here. Two of them fill the space twice. Who looks after the website decides which one stays.';
		} elseif ( GuardNgin_Backup_New::is_running() ) {
			$leave = self::NOW;
		}
		return array( 'number' => self::number(), 'leave' => $leave, 'full' => self::is_full(), 'larger' => self::state()['larger'] && ! self::is_full() );
	}

	/**
	 * Is another plugin the one that makes the backups? Both can be on: then it is UpdraftPlus when that one has a schedule or a backup.
	 *
	 * @return string Its name, empty = no.
	 */
	public static function other() {
		if ( 'manual' !== get_option( 'updraft_interval', 'manual' ) || self::state()['last'] > time() - 30 * DAY_IN_SECONDS ) {
			return '';
		}
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			$dir = explode( '/', (string) $file )[0];
			// Lane 156: not ManageWP. Nobody may count on a backup from there, and GuardNgin takes it away.
			if ( 'worker' !== $dir && isset( GuardNgin_Standard_Install::PLUGINS['updraft']['others'][ $dir ] ) ) {
				return GuardNgin_Standard_Install::PLUGINS['updraft']['others'][ $dir ];
			}
		}
		return '';
	}

	/**
	 * When does the first backup start? In the night of the website, one hour before the round of GuardNgin, which has its own minute on every
	 * website. So it is there before anything is changed. When there is a good one that is newer than that, then when the next one is due.
	 *
	 * @param string $every Schedule, as UpdraftPlus calls it.
	 * @return int
	 */
	public static function first( $every = self::EVERY ) {
		$last = GuardNgin_Backup_Known::last_complete();
		$from = max( time() + 5 * MINUTE_IN_SECONDS, $last ? $last + self::every( $every ) - DAY_IN_SECONDS / 2 : 0 );
		return self::night( $from );
	}

	/**
	 * The first time for a backup after this moment.
	 *
	 * @param int $from Time.
	 * @return int
	 */
	public static function night( $from ) {
		return GuardNgin_Clock::next( $from + HOUR_IN_SECONDS ) - HOUR_IN_SECONDS;
	}

	/**
	 * Seconds between two backups.
	 *
	 * @param string $every Schedule.
	 * @return int 0 = never by itself.
	 */
	public static function every( $every ) {
		$all = wp_get_schedules();
		return 'manual' === $every || '' === $every ? 0 : ( isset( $all[ $every ]['interval'] ) ? (int) $all[ $every ]['interval'] : ( self::EVERY === $every ? 2 : 1 ) * WEEK_IN_SECONDS );
	}

	// ---------------------------------------------------------------- Before a backup starts.

	/**
	 * How much space is missing for one more backup, asked now.
	 *
	 * @param bool     $files With the files, not only the database.
	 * @param int|null $moved See account().
	 * @return array|null need, free, in MB. Null = there is enough, or nobody knows.
	 */
	public static function lack( $files = true, $moved = null ) {
		$last = GuardNgin_Backup_Known::last_complete();
		if ( ! $last ) {
			return null;
		}
		$set  = self::whole( $last, GuardNgin_Backup_Known::sets()[ $last ] );
		$list = get_option( 'updraft_backup_history' );
		$need = (int) ceil( ( $files ? $set : ( isset( $list[ $last ]['db-size'] ) ? $list[ $last ]['db-size'] : 0 ) ) / MB_IN_BYTES );
		$free = self::free();
		// Here the timers run in the page of a visitor, who would wait for the answer of a program.
		$is   = self::account( $moved, ! defined( 'ALTERNATE_WP_CRON' ) || ! ALTERNATE_WP_CRON );
		// An old number stops no backup, and one from before the last change in the folder of the backups is old.
		if ( $is && $is['quota'] && empty( $is['old'] ) ) {
			$left = max( 0, $is['quota'] - $is['used'] );
			$free = null === $free ? $left : min( $free, $left );
		}
		return null !== $free && $free < $need ? array( 'need' => $need, 'free' => $free ) : null;
	}

	/**
	 * A timer of UpdraftPlus begins. When it asks, its log is in the folder of the backups already, and the time of the folder is a new one.
	 */
	public static function begins() {
		self::$began = self::moved();
		GuardNgin_Backup_New::hold(); // The last one can have died since the last check.
	}

	/**
	 * UpdraftPlus asks whether this backup may start. One that fills the account leaves files that cannot be opened, and then the email and the
	 * website stop too. Only for one by the schedule: a person with "Backup Now" knows why.
	 *
	 * @param mixed $go    What others have said.
	 * @param mixed $files True = the files, by the schedule.
	 * @param mixed $base  True = the database, by the schedule.
	 * @return mixed False = no.
	 */
	public static function may_start( $go, $files = null, $base = null ) {
		$timer = doing_action( 'updraft_backup' ) || doing_action( 'updraft_backup_database' );
		if ( ! $go || ! $timer || ( true !== $files && true !== $base ) || GuardNgin_Site::readonly() ) {
			return $go;
		}
		$stop  = self::state()['stop'];
		$moved = null === self::$began ? PHP_INT_MAX : self::$began;
		if ( $stop && $stop['time'] > time() - HOUR_IN_SECONDS ) {
			// WordPress sometimes runs a timer twice. Since the first time there is only the log of a backup that did not start.
			$moved = max( $stop['moved'], self::moved( false ) );
		}
		$no = self::lack( true === $files, $moved );
		if ( $no || $stop ) {
			self::save( array( 'stop' => $no ? array( 'time' => time(), 'moved' => $moved ) + $no : array() ) );
		}
		$no && GuardNgin_Events::add( 'guard', 'backup-room', 'info', 'A backup did not start: there is too little space in the hosting account', array( 'what' => 'It needs ' . self::mb( $no['need'] ) . ', and ' . self::mb( $no['free'] ) . ' are free.' ) );
		return $no ? false : $go;
	}

	// ---------------------------------------------------------------- What a person reads.

	/**
	 * MB as cPanel shows them.
	 *
	 * @param int $mb MB.
	 * @return string
	 */
	public static function mb( $mb ) {
		return number_format( $mb ) . ' MB';
	}

	/**
	 * The points about the space: one for a person here when there is too little of it, and one for our team when nobody knows it.
	 *
	 * @return array Items.
	 */
	public static function points() {
		$s = self::state();
		if ( ! $s['time'] || ( self::other() && ! $s['stop'] ) ) {
			return array();
		}
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$stop = $s['stop'] && $s['stop']['time'] > $s['last'] ? $s['stop'] : array();
		$n    = self::LEAST;
		if ( $stop || 'full' === $s['why'] ) {
			$next = (int) wp_next_scheduled( 'updraft_backup' );
			$is   = (string) get_option( 'updraft_interval', 'manual' );
			$say  = $stop ? 'On ' . wp_date( 'j F Y, H:i', $stop['time'] ) . ' a backup was due. It needs about ' . self::mb( $stop['need'] ) . ', and ' . self::mb( $stop['free'] ) . ' were free. So GuardNgin did not let it start: a full account stops the email and the website.' . ( $next ? ' The next try: ' . wp_date( 'j F Y, H:i', $next ) . '. ' : ' ' ) : '';
			$say .= 'full' !== $s['why'] ? '' : ( null !== $s['quota'] ? self::account_words( $s, $n ) : 'One backup has about ' . self::mb( $s['set'] ) . '. For ' . $n . ' of them, and a new one, there is not enough space on the disk of the server.' ) . ( self::EVERY === self::want( 'updraft_interval' ) ? '' : ' So GuardNgin does not set one every two weeks. Now it is: ' . self::name( $is ) . '.' );
			$out[] = $t::item( 'backup-room', 'ask', $stop ? 'A backup did not start: too little storage' : 'There is too little storage for the backups', 'This website needs space for ' . $n . ' backups, and its hosting account does not have it. Contact us for a larger one: press "Need help?".' ) + array( 'team' => trim( $say ) ) + ( 'team' === $s['from'] ? array( 'space' => 1 ) : array() ); // space: numbers that our team has entered are old when the account is a larger one.
		}
		if ( null === $s['quota'] && ! $out && ( 'unknown' === $s['why'] || ! self::runs( $s ) ) ) {
			$why   = array(
				'large'   => ' One backup has ' . self::mb( (int) $s['set'] ) . '. More than 2 GB can fill a usual account, so GuardNgin does not make more or larger backups.',
				'blind'   => ' GuardNgin could not measure either how large one backup is, so it does not make more or larger backups.',
				'unknown' => ' One backup has ' . self::mb( (int) $s['set'] ) . ', and UpdraftPlus keeps fewer than ' . self::COPIES . '. Until somebody says it, GuardNgin does not make more or larger backups.',
			);
			$is    = isset( $why[ $s['why'] ] ) ? $why[ $s['why'] ] : ' Until somebody says it, GuardNgin keeps ' . $s['copies'] . ' backups.';
			$out[] = $t::item( 'backup-account', 'ask', 'Nobody knows how much space this hosting account has', ( $s['asked'] ? 'The last numbers are from ' . wp_date( 'Y-m-d', $s['asked'] ) . ', too old to count with.' : 'This server does not tell it to GuardNgin.' ) . $is . ' It stands in cPanel on the right, under "Disk Usage". Enter it here once.' ) + array( 'who' => 'team', 'space' => 1 );
		}
		return $out;
	}

	/**
	 * For our team, and for nobody else: fewer than COPIES fit. Nobody here has to do anything about it.
	 *
	 * @return array Id => title, text.
	 */
	public static function facts() {
		$s = self::state();
		if ( ! $s['fits'] || $s['fits'] >= self::COPIES || $s['why'] || self::other() ) {
			return array();
		}
		return array( 'backup-fewer' => array( 'There is no space for ' . self::COPIES . ' backups, so fewer are kept: ' . $s['fits'], self::account_words( $s, self::COPIES ) ) );
	}

	/**
	 * Do the backups run, without a damaged one? Then nobody has to say how much space there is.
	 *
	 * @param array $s See state().
	 * @return bool
	 */
	private static function runs( $s ) {
		return 'manual' !== get_option( 'updraft_interval', 'manual' ) && 'manual' !== get_option( 'updraft_interval_database', 'manual' ) && $s['last'] > time() - 35 * DAY_IN_SECONDS && ! $s['broken'];
	}

	/**
	 * How much is used, by what, and how much is missing.
	 *
	 * @param array $s See state().
	 * @param int   $n For so many backups.
	 * @return string
	 */
	private static function account_words( $s, $n ) {
		$miss = $s['quota'] ? (int) ceil( $s['rest'] + self::all( $n, $s['set'], self::stay() ) - self::MOST * $s['quota'] / 100 ) : 0;
		$p    = $s['parts'] + array( 'backups' => 0, 'old' => 0, 'site' => null );
		$rest = max( 0, $s['rest'] - $p['old'] - (int) $p['site'] );
		$by   = array();
		foreach ( array( 'backups' => $p['backups'], 'old backup files that UpdraftPlus does not list any more' => $p['old'], 'the website with its database' => (int) $p['site'], null === $p['site'] ? 'the website, its database, mail and everything else' : 'mail and everything else' => $rest ) as $what => $mb ) {
			$mb > 0 && $by[] = $what . ' ' . self::mb( $mb );
		}
		return ( $s['quota'] ? self::mb( $s['used'] ) . ' of ' . self::mb( $s['quota'] ) : self::mb( $s['used'] ) ) . ' are in use' . ( $s['sure'] ? '' : ' (on ' . wp_date( 'j F Y', $s['asked'] ) . ', cPanel has no newer number)' ) . ': ' . implode( ', ', $by ) . '. One backup has ' . self::mb( $s['set'] ) . '. For ' . $n . ' of them, a new one and some free space ' . ( $miss > 0 ? self::mb( $miss ) . ' are missing.' : 'the disk of the server has not enough left.' );
	}

	/**
	 * Why are fewer than COPIES kept, or more in the number of UpdraftPlus? For our team.
	 *
	 * @return string With a space before it. Empty = nothing to say.
	 */
	public static function note() {
		$s   = self::state();
		$why = array(
			'full'    => 'there is too little storage',
			'large'   => 'nobody knows how much space the hosting account has, and one backup has more than 2 GB',
			'blind'   => 'nobody knows how large one backup is',
			'unknown' => 'nobody knows how much space the hosting account has',
		);
		$say = isset( $why[ $s['why'] ] ) && min( self::raw() ) < self::COPIES ? ' GuardNgin does not raise it to ' . self::COPIES . ', because ' . $why[ $s['why'] ] . '.' : '';
		return $say . ( $s['broken'] ? ' Damaged ones do not count, so UpdraftPlus keeps so many more: ' . $s['broken'] . '.' : '' );
	}
}
