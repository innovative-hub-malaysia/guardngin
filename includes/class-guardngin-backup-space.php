<?php
/**
 * How many backups fit into the hosting account? The standard is one every week, and the last 8 are kept: two months. Where the space
 * is tight it is 6, then 4, and never fewer. Somebody who has chosen a schedule that is more frequent keeps it: for a shop, weekly would
 * lose orders. Then so many are kept that the website can go back 8 days at least.
 *
 * Fewer copies cannot be taken back, so there is one rule, in look() and keeps(). GuardNgin lowers only a number that it has written itself, and
 * only when two files of cPanel in a row say that the copies do not fit, each of them newer than the last change in the folder of the backups.
 * The next step waits for a new backup. In doubt the number stays, and our team reads why.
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

/**
 * Class GuardNgin_Backup_Space
 */
class GuardNgin_Backup_Space {

	/**
	 * Option, not loaded with every page. time = of the last look, last = the newest complete backup at that look, broken = damaged backups
	 * in the list, from = who said the two numbers (file and cpanel = cPanel, quota, team), asked = of what time they are, sure = they are new
	 * enough to change the number of backups, quota = MB of the account (0 = no limit), used = MB in use, rest = the same without the backups
	 * that UpdraftPlus deletes one day, files and files_most = how many files the account has and may have (only kept, no point), limit = MB of
	 * the account in the file of cPanel when our team has said the numbers, set = MB of one backup, base = MB of its database, fits = 8, 6, 4,
	 * 0 = not even 4, null = nobody knows. target = this step is right, 0 = GuardNgin leaves it, why = of that (full, large, blind). See keeps()
	 * for the number of backups. less = the first file of cPanel that said that they do not fit is from then. down = a second one has said it
	 * too, and this is the time of the last change in the folder of the backups: the number may go down as long as that is so. parts = what the
	 * space is used for. wrote, step, was = the numbers that GuardNgin has set last, the step they stand for, and the numbers before them,
	 * before = wrote, step and fewer before that, fewer = when GuardNgin has lowered the number for the last time. plans = the two schedules at
	 * the last look. stop = a backup that did not start: time, need, free, moved = the last change in the folder of the backups before it.
	 */
	const OPTION = 'guardngin_backup_space';

	/** So many backups => the account may be so full with them, in percent. cPanel itself warns at 90. */
	const STEPS = array( 8 => 80, 6 => 80, 4 => 90 );

	/** The two halves of a backup: how many UpdraftPlus keeps => how often it makes one. */
	const HALVES = array(
		'updraft_retain'    => 'updraft_interval',
		'updraft_retain_db' => 'updraft_interval_database',
	);

	/** Days that the backups reach back at least, also when one comes every day. */
	const BACK = 8;

	/** The same when files and database have different schedules. Only every now and then both come into one backup, and two of these stay. */
	const BACK_TWO = 15;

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

	/** Seconds for measuring the files. */
	const MEASURE = 6;

	/** Who knows it, in this order. The first one with its whole path: PHP often does not know where programs are. */
	const ASK = array( '/usr/local/cpanel/bin/uapi --output=json Quota get_quota_info', 'uapi --output=json Quota get_quota_info', 'quota -w' );

	/** lane whole: so many backups in which files are missing get a place of their own, beside the good ones. */
	const LOST = 2;

	/** What our team reads while GuardNgin waits. */
	const WAITS = ' GuardNgin lowers the number one step at a time, and only when cPanel has said it in two nights, with numbers that are newer than the last backup. After one step it waits for the next backup.';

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
	 * How many backups fit? The one more is the copy that is made before the oldest one goes.
	 *
	 * @param int      $quota MB of the account, 0 = no limit.
	 * @param int      $rest  MB in use without the backups.
	 * @param int      $set   MB of one backup.
	 * @param int      $have  MB of the backups that are there already.
	 * @param int|null $free  Free MB on the disk of the server. It says nothing about the account, but what is not there cannot be used.
	 * @param bool     $here  Do the backups stay on this server? Else only the one that is being made needs space here.
	 * @param int[]    $least See least().
	 * @param int      $base  MB of the database in one backup, when it has a schedule of its own.
	 * @return int 8, 6, 4. 0 = not even 4.
	 */
	public static function fits( $quota, $rest, $set, $have = 0, $free = null, $here = true, $least = array(), $base = 0 ) {
		foreach ( self::STEPS as $n => $percent ) {
			if ( self::room( $percent, $quota, $rest, self::all( $n, $set, $here, $least, $base ), $here ? $have : 0, $free ) ) {
				return $n;
			}
		}
		return 0;
	}

	/**
	 * Is there space for so many MB of backups?
	 *
	 * @param int      $percent The account may be so full.
	 * @param int      $quota   See fits().
	 * @param int      $rest    See fits().
	 * @param int      $all     MB of them, see all().
	 * @param int      $have    MB of them that are there already.
	 * @param int|null $free    See fits().
	 * @return bool
	 */
	private static function room( $percent, $quota, $rest, $all, $have, $free ) {
		return ( ! $quota || 100 * ( $rest + $all ) <= $percent * $quota ) && ( null === $free || 100 * max( 0, $all - $have ) <= 90 * $free );
	}

	/**
	 * MB of all backups of one step, with the one that is being made.
	 *
	 * @param int   $n     Step, 0 = only what stands in $least.
	 * @param int   $set   See fits().
	 * @param bool  $here  See fits().
	 * @param int[] $least See least().
	 * @param int   $base  See fits().
	 * @return int
	 */
	private static function all( $n, $set, $here, $least, $base ) {
		$least += array_fill_keys( array_keys( self::HALVES ), 0 );
		$files  = max( $n, $least['updraft_retain'] );
		return $here ? ( $files + 1 ) * $set + max( 0, $least['updraft_retain_db'] - $files ) * $base : $set;
	}

	/**
	 * From one number to the next one. Never more than one step, so that one wrong answer does not cost many backups.
	 *
	 * @param int $is   So many are kept now: 8, 6 or 4.
	 * @param int $fits So many fit.
	 * @return int
	 */
	public static function step( $is, $fits ) {
		$all = array_keys( self::STEPS );
		$at  = array_search( $is, $all, true );
		$to  = array_search( max( $fits, min( $all ) ), $all, true );
		return $all[ $at + ( $to <=> $at ) ];
	}

	// ---------------------------------------------------------------- How often.

	/**
	 * Is this schedule at least as good as the standard, one every week?
	 *
	 * @param string $every Schedule, as UpdraftPlus calls it.
	 * @return bool
	 */
	public static function often( $every ) {
		$all = wp_get_schedules();
		return 'weekly' === $every || ( isset( $all[ $every ]['interval'] ) && $all[ $every ]['interval'] > 0 && $all[ $every ]['interval'] <= WEEK_IN_SECONDS );
	}

	/**
	 * The schedule that is right for one half. What somebody has chosen stays when it is at least weekly. Else it is weekly, and the database
	 * goes with the files: with the same schedule both come into one backup.
	 *
	 * @param string $name Setting, one of HALVES.
	 * @return string
	 */
	public static function want( $name ) {
		foreach ( array( $name, 'updraft_interval' ) as $half ) {
			$is = (string) get_option( $half, 'manual' );
			if ( self::often( $is ) ) {
				return $is;
			}
		}
		return 'weekly';
	}

	/**
	 * Do files and database have different schedules?
	 *
	 * @return bool
	 */
	private static function apart() {
		return self::want( 'updraft_interval' ) !== self::want( 'updraft_interval_database' );
	}

	/**
	 * So many backups are needed at least to go back 8 days. More than 4 only when they come more often than every week.
	 *
	 * @return int[] One of HALVES => number.
	 */
	private static function least() {
		$back = ( self::apart() ? self::BACK_TWO : self::BACK ) * DAY_IN_SECONDS;
		$out  = array();
		foreach ( self::HALVES as $keep => $name ) {
			$out[ $keep ] = (int) ceil( $back / self::every( self::want( $name ) ) );
		}
		return $out;
	}

	/**
	 * With two different schedules: has this set only the files, or only the database, and nothing of that is missing? It belongs to another one
	 * and is no damaged backup. UpdraftPlus counts and deletes each half for itself.
	 *
	 * @param array $set See GuardNgin_Check_Backup::one().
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
		);
		return isset( $own[ $every ] ) ? $own[ $every ] : ( in_array( $every, array( 'daily', 'weekly', 'fortnightly', 'monthly' ), true ) || ! isset( wp_get_schedules()[ $every ] ) ? $every : self::called( $every ) );
	}

	/**
	 * A schedule in words, for a sentence.
	 *
	 * @param string $every Schedule.
	 * @return string
	 */
	public static function called( $every ) {
		$hours = self::every( $every ) / HOUR_IN_SECONDS;
		if ( 168 === (int) $hours ) {
			return 'every week';
		}
		$days = $hours / 24;
		$one  = $days >= 1 ? array( 'day', round( $days, 1 ) ) : array( 'hour', round( $hours, 1 ) );
		return 'every ' . ( 1.0 === (float) $one[1] ? $one[0] : $one[1] . ' ' . $one[0] . 's' );
	}

	/**
	 * How far back does the website get with them?
	 *
	 * @param string $keep One of HALVES.
	 * @param int    $n    So many are kept.
	 * @return string
	 */
	public static function back( $keep, $n ) {
		$every = self::every( self::want( self::HALVES[ $keep ] ) );
		return WEEK_IN_SECONDS === $every ? $n . ' weeks' : (int) floor( $n * $every / DAY_IN_SECONDS ) . ' days';
	}

	/**
	 * Somebody has chosen another schedule that is good too. It stays. One line in History says so, and nobody has to do anything.
	 *
	 * @return bool Has one of the two changed? Then the backups are counted anew.
	 */
	private static function changed() {
		$was = self::state()['plans'];
		$is  = array();
		$say = array();
		foreach ( array( 'updraft_interval' => 'files', 'updraft_interval_database' => 'database' ) as $name => $half ) {
			$is[ $name ] = (string) get_option( $name, 'manual' );
			if ( isset( $was[ $name ] ) && $was[ $name ] !== $is[ $name ] && self::often( $is[ $name ] ) ) {
				$say[] = 'How often it saves the ' . $half . ': before ' . self::name( $was[ $name ] ) . ', then ' . self::name( $is[ $name ] ) . '. It stays like that.';
			}
		}
		if ( $is === $was ) {
			return false;
		}
		self::planned( $is );
		$say && GuardNgin_Events::add( 'plugin', 'standard-updraft-changed', 'info', 'Somebody changed settings of UpdraftPlus: ' . count( $say ), array( 'what' => implode( ' ', $say ) ) );
		return true;
	}

	/**
	 * Note the schedules. Also before GuardNgin sets one: that is no change of somebody else.
	 *
	 * @param string[] $plans Setting => schedule.
	 */
	public static function planned( $plans ) {
		self::save( array( 'plans' => $plans + self::state()['plans'] ) );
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
		$fit = self::numbers()['fit'];
		$say = 'the hosting account has ' . ( (int) $quota ? self::mb( $quota ) : 'no limit' ) . ', and ' . self::mb( $used ) . ' are in use. ' . ( $fit ? 'There is space for ' . $fit . ' backups.' : 'There is not enough space for ' . self::fewest() . ' backups.' );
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
		return ( is_array( $s ) ? $s : array() ) + array( 'time' => 0, 'last' => 0, 'broken' => 0, 'from' => '', 'asked' => 0, 'sure' => true, 'quota' => null, 'used' => null, 'rest' => null, 'files' => null, 'files_most' => null, 'limit' => null, 'set' => null, 'base' => 0, 'fits' => null, 'target' => 0, 'less' => 0, 'down' => 0, 'why' => '', 'parts' => array(), 'wrote' => array(), 'step' => 0, 'was' => array(), 'before' => array(), 'fewer' => 0, 'plans' => array(), 'stop' => array() );
	}

	/**
	 * The numbers for a person of our team. All sizes in MB.
	 *
	 * @return array Name => value. Null = nobody knows.
	 */
	public static function numbers() {
		$s     = self::state();
		$known = null !== $s['quota'];
		$keep  = self::keeps();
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
			'fit'             => $s['fits'] ? max( $s['fits'], self::least()['updraft_retain'] ) : $s['fits'],
			'schedule'        => array( 'files' => get_option( 'updraft_interval', null ), 'database' => get_option( 'updraft_interval_database', null ) ),
			'kept_now'        => array( 'files' => get_option( 'updraft_retain', null ), 'database' => get_option( 'updraft_retain_db', null ) ),
			'too_much_since'  => $s['less'] ? wp_date( 'Y-m-d H:i', $s['less'] ) : null,
			'guardngin_wants' => $s['target'] ? array( 'files' => $keep['updraft_retain'], 'database' => $keep['updraft_retain_db'] ) : null,
		);
	}

	/**
	 * Keep it.
	 *
	 * @param array $new Parts that are new.
	 */
	private static function save( $new ) {
		$new += self::state();
		if ( GuardNgin_Runner::readonly() ) {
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
	 * Look whether the number of backups is still right: once a week, and after each finished backup. Only in a check, never in the page of a
	 * visitor.
	 *
	 * @param array|null $team What our team says, see account().
	 * @param bool       $now  Also when the last look was not long ago.
	 * @return bool False = nobody can see the backups now.
	 */
	public static function look( $team = null, $now = false ) {
		GuardNgin_Runner::load( 'backup' );
		$now  = self::changed() || $now;
		$s    = self::state();
		$sets = GuardNgin_Check_Backup::sets();
		$good = array_filter( wp_list_pluck( $sets, 'complete' ) );
		$last = $good ? max( array_keys( $good ) ) : 0;
		$bad  = count( array_filter( wp_list_pluck( $sets, 'wrong' ) ) );
		// lane whole: those in which files are missing too, but not without end. On a slow server every new one can be like that, and they would fill
		// the account. The last good one stays anyway, see GuardNgin_Backup_New::hold().
		$bad += min( self::LOST, count( array_filter( $sets, static function ( $set ) {
			return ! $set['wrong'] && $set['names']['lost'];
		} ) ) );
		// The numbers were old, or one file has said that it is too much: every night, until cPanel has written new ones.
		if ( ! $team && ! $now && $s['time'] > time() - ( $s['sure'] && ! $s['less'] ? self::AGAIN : DAY_IN_SECONDS / 2 ) && $s['last'] === $last && $s['broken'] === $bad ) {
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
		$known    = null !== $s['quota'];
		$base     = null;
		$web      = null;
		if ( ! $big ) {
			$web  = self::files();
			$base = self::database();
			$big  = null === $web || null === $base ? null : $web + $base;
			// A backup is never larger than everything together.
			$big = $known ? ( null === $big ? $s['used'] : min( $big, $s['used'] ) ) : $big;
		}
		$free        = self::free();
		$s['broken'] = $bad;
		$s['set']    = $big;
		$s['base']   = min( (int) $big, self::base( $base ) );
		$s['fits']   = $known ? self::fits( $s['quota'], $s['rest'], $big, $here, $free, self::stay(), self::least(), $s['base'] ) : null;
		// Nobody knows the account: then only what is surely too much.
		$s['why'] = '';
		if ( ! $known && null === $big ) {
			$s['why'] = 'blind';
		} elseif ( ! $known && $big > self::LARGE ) {
			$s['why'] = 'large';
		} elseif ( $known ? ! $s['fits'] : ! self::fits( 0, 0, $big, $here, $free, self::stay() ) ) {
			$s['why'] = 'full';
		}
		$own = self::own();
		if ( $own ) {
			// Without an answer, or with an old one, no backup is lost and none comes to it: the number stays.
			$s['target'] = $known && $s['sure'] ? self::step( $own, $s['fits'] ) : $own;
		} else {
			$s['target'] = $s['why'] ? 0 : ( $known && $s['sure'] ? $s['fits'] : min( array_keys( self::STEPS ) ) );
		}
		// Fewer: see the top of this file. Two nights, so that it is not twice the same. What is kept in another place is no help here, and it is
		// lost there. After one step down UpdraftPlus deletes the oldest ones only when it has made a new one: before that nobody can see
		// whether the step was enough.
		$s['down'] = 0;
		if ( $is && 'file' === $is['from'] && $s['sure'] && ! self::far() ) {
			$s['less'] = $last > $s['fewer'] && self::tight( $s, $here, $free ) ? ( $s['less'] ? $s['less'] : $is['asked'] ) : 0;
			$s['down'] = $s['less'] && $is['asked'] - $s['less'] >= DAY_IN_SECONDS / 2 ? self::moved() : 0;
		}
		$s['parts'] = array();
		if ( $known && ! $s['fits'] ) {
			$web        = null === $web ? self::files() : $web;
			$base       = null === $base ? self::database() : $base;
			$old        = GuardNgin_Backup_Old::size();
			$s['parts'] = array( 'backups' => $here, 'old' => $old, 'site' => null === $web || null === $base ? null : min( $web + $base, max( 0, $s['rest'] - $old ) ) );
		}
		self::save( array( 'time' => time(), 'last' => $last ) + $s );
		return true;
	}

	/**
	 * GuardNgin itself has set more than fits.
	 *
	 * @param array    $s    See state(), with the numbers of now.
	 * @param int      $here See here().
	 * @param int|null $free See fits().
	 * @return bool
	 */
	private static function tight( $s, $here, $free ) {
		$now = self::keeps( $s, false );
		return self::keeps( $s, true ) !== $now && ! self::room( self::STEPS[8], $s['quota'], $s['rest'], self::all( 0, $s['set'], self::stay(), $now, $s['base'] ), self::stay() ? $here : 0, $free );
	}

	/**
	 * The step that GuardNgin itself is responsible for.
	 *
	 * @return int 8, 6, 4. 0 = there is none.
	 */
	private static function own() {
		$all = self::mine();
		return $all ? reset( $all ) : 0;
	}

	/**
	 * The numbers that GuardNgin itself is responsible for: it has written them, and they still stand there. Every other number is one of a person,
	 * also when it is 8, 6 or 4.
	 *
	 * @return int[] Some of HALVES => step.
	 */
	private static function mine() {
		$out   = array();
		$s     = self::state();
		$state = GuardNgin_Standard::state( 'updraft' );
		foreach ( $state['agreed'] ? array_keys( self::HALVES ) : array() as $name ) {
			$is = (string) get_option( $name, '' );
			if ( '' !== $is && ! array_key_exists( $name, $state['kept'] ) && $s['step'] && isset( $s['wrote'][ $name ] ) && $s['wrote'][ $name ] === $is ) {
				$out[ $name ] = $s['step'];
			}
		}
		return $out;
	}

	/**
	 * The backups that take space now and go away by themselves one day. Not one that is damaged, that a person keeps for ever, or that was
	 * brought here from another place: UpdraftPlus does not delete these, or later than the others. See also half().
	 *
	 * @param array $sets  See GuardNgin_Check_Backup::sets().
	 * @param int   $until Only files that are not newer than this. 0 = all.
	 * @return int MB.
	 */
	private static function here( $sets, $until = 0 ) {
		$list = (array) get_option( 'updraft_backup_history', array() );
		$mine = get_option( GuardNgin_Backup_New::STATE );
		$mine = isset( $mine['keep'] ) ? (array) $mine['keep'] : array(); // Marked by GuardNgin, for some days only.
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
	 * The largest database of the last three backups that have one.
	 *
	 * @param int|null $now MB of the tables, when there is no backup yet.
	 * @return int MB.
	 */
	private static function base( $now ) {
		$list = array_filter( (array) get_option( 'updraft_backup_history', array() ), 'is_array' );
		krsort( $list );
		$size = array_slice( array_filter( array_column( $list, 'db-size' ) ), 0, 3 ); // One with only the files has none.
		return $size ? (int) ceil( max( $size ) / MB_IN_BYTES ) : (int) $now;
	}

	/**
	 * Does UpdraftPlus send the backups to another place?
	 *
	 * @return bool
	 */
	public static function far() {
		return (bool) array_diff( array_filter( (array) get_option( 'updraft_service', array() ), 'is_string' ), array( 'none', 'email', '' ) );
	}

	/**
	 * How large is one backup? The largest of the last three: the next one can be larger than the last one.
	 *
	 * @param array $good Complete ones, the newest first.
	 * @return int|null MB. Null = there is none.
	 */
	private static function big( $good ) {
		$size = wp_list_pluck( array_slice( $good, 0, 3, true ), 'size' );
		return $size ? (int) ceil( max( $size ) / MB_IN_BYTES ) : null;
	}

	/**
	 * Size of the files that go into a backup. A compressed set is smaller, but pictures hardly get smaller.
	 *
	 * @return int|null MB. Null = not measured in time, or a folder cannot be read.
	 */
	private static function files() {
		$until = microtime( true ) + self::MEASURE;
		$sum   = 0;
		$skip  = array_map( 'wp_normalize_path', array( WP_CONTENT_DIR . '/cache', WP_CONTENT_DIR . '/upgrade', WP_CONTENT_DIR . '/upgrade-temp-backup', GuardNgin_Tools::updraft_dir() ) );
		try {
			$all = new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( WP_CONTENT_DIR, FilesystemIterator::SKIP_DOTS ),
				static function ( $f ) use ( $skip ) {
					return ! $f->isLink() && ! in_array( wp_normalize_path( $f->getPathname() ), $skip, true );
				}
			);
			foreach ( new RecursiveIteratorIterator( $all, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD ) as $f ) {
				$sum += $f->isFile() ? (int) $f->getSize() : 0;
				if ( microtime( true ) > $until ) {
					return $sum > self::LARGE * MB_IN_BYTES ? (int) ceil( $sum / MB_IN_BYTES ) : null;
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
	 * So many good backups are right for the step of now. A number that GuardNgin has written goes down only when two files of cPanel have said
	 * so, whatever the reason is: less space, another schedule, or a damaged backup that is gone.
	 *
	 * @param array|null $s    See state().
	 * @param bool|null  $down May it go down? Null = as in the state.
	 * @return int[] One of HALVES => number.
	 */
	private static function keeps( $s = null, $down = null ) {
		$s    = null === $s ? self::state() : $s;
		$down = null === $down ? $s['down'] && self::moved() === $s['down'] : $down;
		$down = $down && ! GuardNgin_Backup_New::is_last_bad(); // lane whole
		$mine = self::mine();
		$out  = array();
		foreach ( self::least() as $name => $least ) {
			$is = self::kept( $s )[ $name ];
			// More of a frequent schedule only where they fit for sure. What is kept already is not made fewer than 8 days.
			$n            = max( $s['target'] ? $s['target'] : self::fewest( false ), min( $least, $s['fits'] && $s['sure'] ? $least : $is ) );
			$out[ $name ] = isset( $mine[ $name ] ) && ! $down ? max( $n, $is ) : $n;
		}
		return $out;
	}

	/**
	 * So many good ones UpdraftPlus keeps now.
	 *
	 * @param array $s See state().
	 * @return int[] One of HALVES => number.
	 */
	private static function kept( $s ) {
		$out = array();
		foreach ( array_keys( self::HALVES ) as $name ) {
			$out[ $name ] = (int) get_option( $name, 0 ) - $s['broken'];
		}
		return $out;
	}

	/**
	 * Numbers that a person has set, and that are higher than what GuardNgin would set. It never lowers them by itself.
	 *
	 * @return int[] Some of HALVES => good ones that are kept.
	 */
	private static function higher() {
		$keep = self::keeps();
		$out  = array();
		foreach ( array_diff_key( self::kept( self::state() ), self::mine() ) as $name => $is ) {
			if ( $is > $keep[ $name ] ) {
				$out[ $name ] = $is;
			}
		}
		return $out;
	}

	/**
	 * So much space is missing for the numbers that UpdraftPlus has now, whoever has set them.
	 *
	 * @param array $s See state().
	 * @return int MB. 0 = there is enough, or nobody knows.
	 */
	private static function missing( $s ) {
		return $s['quota'] && null !== $s['set'] ? max( 0, (int) ceil( $s['rest'] + self::all( 0, $s['set'], self::stay(), self::kept( $s ), $s['base'] ) - self::STEPS[4] * $s['quota'] / 100 ) ) : 0;
	}

	/**
	 * GuardNgin never keeps fewer good ones than this.
	 *
	 * @param bool $often With a schedule that is more frequent than weekly these are more.
	 * @return int
	 */
	private static function fewest( $often = true ) {
		return max( min( array_keys( self::STEPS ) ), $often ? self::least()['updraft_retain'] : 0 );
	}

	/**
	 * The numbers for UpdraftPlus. It counts a damaged backup like a good one, so it gets one more for each of them.
	 *
	 * @return array good = so many good ones are kept, number = what UpdraftPlus is told, both for each of HALVES. own = the numbers of now that
	 *               GuardNgin has set, leave = why GuardNgin changes nothing (empty = it does), room = the space is the reason, and points() says it,
	 *               known = is the space of the account known, and new enough? higher = see higher(). much = there is too little space for the numbers
	 *               of now, and points() says it.
	 */
	public static function plan() {
		self::state()['time'] || self::look();
		$s     = self::state();
		$leave = '';
		$room  = false;
		if ( self::other() ) {
			$leave = 'Another plugin for backups is on too: ' . self::other() . '. So GuardNgin changes nothing here. Two of them fill the space twice. Who looks after the website decides which one stays.';
		} elseif ( GuardNgin_Backup_New::is_running() ) {
			$leave = 'UpdraftPlus is making a backup at the moment. GuardNgin sets this in the next night.';
		} elseif ( ! $s['target'] ) {
			$leave = 'GuardNgin does not set this by itself, because of the space in the hosting account.';
			$room  = true;
		}
		$good = self::keeps();
		return array( 'good' => $good, 'number' => self::told( $good ), 'own' => array_keys( self::mine() ), 'leave' => $leave, 'room' => $room, 'known' => null !== $s['quota'] && $s['sure'], 'higher' => self::higher(), 'much' => self::missing( $s ) > 0 );
	}

	/**
	 * What UpdraftPlus is told for so many good ones.
	 *
	 * @param int[] $good See keeps().
	 * @return string[]
	 */
	private static function told( $good ) {
		$broken = self::state()['broken'];
		return array_map( static function ( $n ) use ( $broken ) {
			return (string) ( $n + $broken );
		}, $good );
	}

	/**
	 * Is another plugin the one that makes the backups? Both can be on: then it is UpdraftPlus when that one has a schedule or a backup.
	 *
	 * @return string Its name, empty = no.
	 */
	private static function other() {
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
	 * GuardNgin is writing these numbers into UpdraftPlus. Noted before it: what is there later and is not this one is from a person.
	 *
	 * @param array $values Settings that are written, also others.
	 */
	public static function wrote( $values ) {
		$s    = self::state();
		$is   = array_map( 'strval', array_intersect_key( $values, self::HALVES ) );
		$new  = array_intersect_assoc( $is, self::told( self::keeps() ) );
		$open = get_option( GuardNgin_Standard_Timer::OPEN );
		if ( $is && ! $new && $s['before'] && empty( $open['undo'] ) && ! array_diff_assoc( $is, $s['was'] ) ) {
			// The website was not as before, and the old numbers come back: again those of GuardNgin, or of a person.
			self::save( $s['before'] + array( 'before' => array(), 'less' => 0, 'down' => 0 ) );
			return;
		}
		if ( $s['target'] && $new && ( array_diff_assoc( $new, $s['wrote'] ) || $s['step'] !== $s['target'] ) ) {
			$was   = array();
			$fewer = $s['fewer'];
			foreach ( $new as $name => $to ) {
				$was[ $name ] = (string) get_option( $name, '' );
				$fewer        = (int) $to < (int) $was[ $name ] ? time() : $fewer;
			}
			// The next step down needs two new files again.
			self::save( array( 'wrote' => $new + $s['wrote'], 'step' => $s['target'], 'was' => $was, 'fewer' => $fewer, 'before' => array( 'wrote' => $s['wrote'], 'step' => $s['step'], 'fewer' => $s['fewer'] ), 'less' => 0, 'down' => 0 ) );
		}
	}

	/**
	 * When does the first backup start? In the night of the website, one hour before the round of GuardNgin, which has its own minute on every
	 * website. So it is there before anything is changed. When there is a good one that is newer than that, then when the next one is due.
	 *
	 * @param string $every Schedule, as UpdraftPlus calls it.
	 * @return int
	 */
	public static function first( $every = 'weekly' ) {
		GuardNgin_Runner::load( 'backup' ); // The settings go on in a request in which no check has run.
		$last = GuardNgin_Check_Backup::last_complete();
		$from = max( time() + 5 * MINUTE_IN_SECONDS, $last ? $last + self::every( $every ) - DAY_IN_SECONDS / 2 : 0 );
		return GuardNgin_Schedule::next( $from + HOUR_IN_SECONDS ) - HOUR_IN_SECONDS;
	}

	/**
	 * Seconds between two backups.
	 *
	 * @param string $every Schedule.
	 * @return int 0 = never by itself.
	 */
	public static function every( $every ) {
		$all = wp_get_schedules();
		return 'manual' === $every || '' === $every ? 0 : ( isset( $all[ $every ]['interval'] ) ? (int) $all[ $every ]['interval'] : WEEK_IN_SECONDS );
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
		GuardNgin_Runner::load( 'backup' );
		$last = GuardNgin_Check_Backup::last_complete();
		if ( ! $last ) {
			return null;
		}
		$set  = GuardNgin_Check_Backup::sets()[ $last ]['size'];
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
		if ( ! $go || ! $timer || ( true !== $files && true !== $base ) || GuardNgin_Runner::readonly() ) {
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
	 * Points for our team about the space.
	 *
	 * @return array Items.
	 */
	public static function points() {
		$s = self::state();
		if ( ! $s['time'] || ( self::other() && ! $s['stop'] ) ) {
			return array();
		}
		$t    = 'GuardNgin_Tools';
		// Numbers of our team are old when the package is a larger one now: then it can enter the new ones.
		$team = array( 'who' => 'team' ) + ( 'team' === $s['from'] ? array( 'space' => 1 ) : array() );
		$out  = array();
		$stop = $s['stop'] && $s['stop']['time'] > $s['last'] ? $s['stop'] : array();
		$full = null !== $s['fits'] && ! $s['fits'] ? self::account_words( $s, self::fewest(), self::all( min( array_keys( self::STEPS ) ), $s['set'], self::stay(), self::least(), $s['base'] ) ) : '';
		$much = self::missing( $s );
		$more = self::higher();
		$stay = $more ? ' Somebody has chosen in UpdraftPlus to keep ' . max( $more ) . '. GuardNgin never lowers a number of somebody.' : '';
		$help = ' What helps: ' . ( $more ? 'a smaller number in UpdraftPlus > Settings, ' : '' ) . 'a larger hosting package, or less in this one' . ( ! empty( $s['parts']['old'] ) ? '. First the old backup files, they have a point of their own' : ', such as old emails' ) . '.';
		if ( $stop ) {
			$next  = (int) wp_next_scheduled( 'updraft_backup' );
			$say   = 'On ' . wp_date( 'j F Y, H:i', $stop['time'] ) . ' a backup was due. It needs about ' . self::mb( $stop['need'] ) . ', as much as the last complete one, and ' . self::mb( $stop['free'] ) . ' were free: ' . self::mb( $stop['need'] - $stop['free'] ) . ' are missing. So GuardNgin did not let it start. A full account stops the email and the website, and the backup would have been damaged.' . ( $next ? ' The next try: ' . wp_date( 'j F Y, H:i', $next ) . '.' : '' );
			$out[] = $t::item( 'backup-room', 'ask', 'A backup did not start: too little space in the hosting account', $say . ( $full ? ' ' . $full : '' ) . $help ) + $team;
		} elseif ( $full ) {
			$out[] = $t::item( 'backup-room', 'ask', 'The backups do not fit into this hosting account', $full . ( self::own() > min( array_keys( self::STEPS ) ) && self::keeps()['updraft_retain'] > self::fewest() ? self::WAITS . ' It never keeps fewer than ' . self::fewest() . '.' : self::stays( $s ) ) . $stay . $help ) + $team;
		} elseif ( 'full' === $s['why'] ) {
			$out[] = $t::item( 'backup-room', 'ask', 'The backups do not fit into this hosting account', 'One backup has about ' . self::mb( $s['set'] ) . '. For ' . self::fewest( false ) . ' of them, and a new one, there is not enough space on the disk of the server.' . self::stays( $s ) . $help ) + $team;
		} elseif ( $much && ( $more || ( self::own() && ( ! $s['sure'] || self::far() ) ) ) ) {
			// One that GuardNgin has set itself, and that it can lower soon, is no point.
			$now   = self::kept( $s );
			$out[] = $t::item( 'backup-room', 'ask', 'The backups do not fit into this hosting account', self::account_words( $s, max( $now ), self::all( 0, $s['set'], self::stay(), $now, $s['base'] ) ) . ( $stay ? $stay : ( self::far() ? ' They go to another place too, so GuardNgin does not lower the number by itself.' : self::WAITS ) ) . $help ) + $team;
		}
		if ( null === $s['quota'] && ! $out && ! self::runs( $s ) ) {
			$why   = array(
				'large' => ' One backup has ' . self::mb( (int) $s['set'] ) . '. More than 2 GB can fill a usual account, so GuardNgin sets no schedule and no number by itself.',
				'blind' => ' GuardNgin could not measure either how large one backup is, so it sets no schedule and no number by itself.',
			);
			$is    = isset( $why[ $s['why'] ] ) && ! $s['target'] ? $why[ $s['why'] ] : ' Until somebody says it, GuardNgin ' . ( self::own() ? 'changes the number of backups no more.' : 'keeps 4 backups.' );
			$out[] = $t::item( 'backup-account', 'ask', 'Nobody knows how much space this hosting account has', ( $s['asked'] ? 'The last numbers are from ' . wp_date( 'Y-m-d', $s['asked'] ) . ', too old to count with.' : 'This server does not tell it to GuardNgin.' ) . $is . ' It stands in cPanel on the right, under "Disk Usage". Enter it here once.' ) + $team + array( 'space' => 1 );
		}
		return $out;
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
	 * What happens with the backups when not even the fewest fit.
	 *
	 * @param array $s See state().
	 * @return string With a space before it.
	 */
	private static function stays( $s ) {
		$is  = (string) get_option( 'updraft_interval', 'manual' );
		$say = ' GuardNgin never keeps fewer than ' . self::fewest();
		if ( $s['target'] ) {
			return $say . ', so it changes nothing.';
		}
		return $say . ( 'weekly' === self::want( 'updraft_interval' ) ? ' weekly ones' : ', to go back ' . self::BACK . ' days' ) . ', so ' . ( 'manual' === $is ? 'it sets no schedule.' : 'the backups stay as they are: ' . self::name( $is ) . '.' );
	}

	/**
	 * How much is used, by what, and how much is missing.
	 *
	 * @param array $s    See state().
	 * @param int   $n    For so many backups.
	 * @param int   $need MB of them, see all().
	 * @return string
	 */
	private static function account_words( $s, $n, $need ) {
		$miss = $s['quota'] ? (int) ceil( $s['rest'] + $need - self::STEPS[4] * $s['quota'] / 100 ) : 0;
		$p    = $s['parts'] + array( 'backups' => 0, 'old' => 0, 'site' => null );
		$rest = max( 0, $s['rest'] - $p['old'] - (int) $p['site'] );
		$by   = array();
		foreach ( array( 'backups' => $p['backups'], 'old backup files that UpdraftPlus does not list any more' => $p['old'], 'the website with its database' => (int) $p['site'], null === $p['site'] ? 'the website, its database, mail and everything else' : 'mail and everything else' => $rest ) as $what => $mb ) {
			$mb > 0 && $by[] = $what . ' ' . self::mb( $mb );
		}
		return ( $s['quota'] ? self::mb( $s['used'] ) . ' of ' . self::mb( $s['quota'] ) : self::mb( $s['used'] ) ) . ' are in use' . ( $s['sure'] ? '' : ' (on ' . wp_date( 'j F Y', $s['asked'] ) . ', cPanel has no newer number)' ) . ': ' . implode( ', ', $by ) . '. One backup has ' . self::mb( $s['set'] ) . '. For ' . $n . ' of them, a new one and some free space ' . ( $miss > 0 ? self::mb( $miss ) . ' are missing.' : 'the disk of the server has not enough left.' );
	}

	/**
	 * Why are fewer than 8 kept, or more than that number in UpdraftPlus? For our team.
	 *
	 * @return string With a space before it. Empty = nothing to say.
	 */
	public static function note() {
		$s = self::state();
		if ( ! self::own() ) {
			return '';
		}
		$n   = self::keeps()['updraft_retain'];
		$all = max( array_keys( self::STEPS ) );
		$say = '';
		if ( $n < $all ) {
			$say = ' GuardNgin keeps ' . $n;
			if ( null === $s['quota'] ) {
				$say .= ', because nobody knows how much space the hosting account has.';
			} elseif ( $s['fits'] > $n ) {
				$say .= ' and not ' . $s['fits'] . ( $s['sure'] ? ' yet. It goes up one step at a time.' : ', because the numbers of cPanel are from ' . wp_date( 'Y-m-d H:i', $s['asked'] ) . ': older than 2 days, or older than the last backup. GuardNgin looks every night whether there are new ones.' );
			} else {
				$say .= ' and not ' . $all . ', because of the space: ' . ( $s['quota'] ? self::mb( $s['used'] ) . ' of ' . self::mb( $s['quota'] ) . ' were in use on ' . wp_date( 'Y-m-d', $s['asked'] ) . ', and one backup has ' . self::mb( $s['set'] ) . '.' : 'the disk of the server has not enough left.' );
			}
		}
		if ( $s['less'] ) {
			$say .= ' On ' . wp_date( 'Y-m-d', $s['less'] ) . ' cPanel said that these are too many.' . self::WAITS;
		}
		return $say . ( $s['broken'] ? ' Damaged ones do not count, so UpdraftPlus keeps so many more: ' . $s['broken'] . '.' : '' );
	}

	/**
	 * The button that changes the number of GuardNgin later, by itself.
	 *
	 * @return array See GuardNgin_Standard_Profile::buttons().
	 */
	public static function button() {
		$s    = self::state();
		// Files and database have the same number, or the schedules are different ones: then the one that changes.
		foreach ( self::told( self::keeps() ) as $name => $to ) {
			$is = (string) get_option( $name, '' );
			// After the change the old number is only in the note.
			$from = $is === $to && isset( $s['was'][ $name ] ) ? $s['was'][ $name ] : $is;
			if ( $from !== $to ) {
				break;
			}
		}
		$why  = $s['quota'] ? 'The hosting account has ' . self::mb( $s['quota'] ) . ', ' . self::mb( $s['used'] ) . ' are in use, and one backup has ' . self::mb( $s['set'] ) . '.' : 'It depends on the space that is free.';
		$why .= $s['broken'] ? ' Damaged backups in the list: ' . $s['broken'] . '. They do not count, so UpdraftPlus keeps so many more.' : '';
		$less = (int) $to < (int) $from;
		return array(
			'title' => 'Change how many backups UpdraftPlus keeps',
			'says'  => 'GuardNgin changes how many backups are kept: from ' . $is . ' to ' . $to,
			'why'   => $why . ( $less ? ' Fewer than ' . self::fewest() . ' good ones are never kept.' : '' ),
			'done'  => 'GuardNgin keeps ' . $to . ' backups of this website now. Before it was ' . $from . '. ' . $why . ( $less ? ' UpdraftPlus deletes the oldest ones after its next backup. Undo does not bring deleted backups back, it only sets the number back.' : '' ),
			'auto'  => true,
		);
	}
}
