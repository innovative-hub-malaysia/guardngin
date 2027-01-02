<?php
/**
 * The newest backup is damaged, old, or missing: let UpdraftPlus make a new one, and look later whether it is good. Only when that
 * does not help a person is needed.
 *
 * GuardNgin makes no backup itself. It plans the same call that the button "Backup Now" uses, so the new one goes to the storage that
 * is set there. Before that it marks the good older backups with the mark of UpdraftPlus for "never delete": a new backup can
 * push out the oldest one, and that can be the last one that works.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-clock.php';
require_once __DIR__ . '/class-guardngin-backup-known.php';
require_once __DIR__ . '/class-guardngin-backup-smaller.php';

/**
 * Class GuardNgin_Backup_New
 */
class GuardNgin_Backup_New {

	/** Option: time (when it starts), was (time of the newest complete one before it), own (false = UpdraftPlus had planned it itself), keep (times of marked backups), end, bad (why it did not help), lost (files are missing in the new one too). */
	const STATE = 'guardngin_backup_new';

	/** The fix. */
	const FIX = 'backup-new';

	/** The call of UpdraftPlus for files and database together. */
	const CALL = 'updraft_backupnow_backup_all';

	/** So long a backup may take until GuardNgin says that nothing came of it. When it is still working: three days. */
	const WAIT = 20 * HOUR_IN_SECONDS;

	/** After a try that did not help: wait so long until the next one. */
	const AGAIN = 7 * DAY_IN_SECONDS;

	/** lane solved: so long after its time a new backup may have no end. */
	const LIMIT = 2 * DAY_IN_SECONDS;

	/** UpdraftPlus makes one by itself within this time: wait for that one. */
	const SOON = 26 * HOUR_IN_SECONDS;

	/** lane 156: the same when something waits for it that goes by day too. */
	const HURRY = 3 * HOUR_IN_SECONDS;

	/** Free space that must stay beside the new backup. */
	const SPARE = 500 * MB_IN_BYTES;

	/** Only up to this size it is proven that the space is there, and only for so many seconds. The website uses the same disk. */
	const PROOF = 500 * MB_IN_BYTES;
	const TIME  = 10;

	// lane whole.
	/** Setting of UpdraftPlus: MB of a zip file, and what it takes when nobody has set it. */
	const SPLIT = 'updraft_split_every';
	const USUAL = 400;

	/** MB: the standard. */
	const ZIP = 50;

	/** MB, where two runs of UpdraftPlus wrote at the same time, and the option that remembers it. So the line in History begins that says it. */
	const LESS  = 25;
	const SMALL = 'guardngin_backup_zip';
	const SAYS  = 'GuardNgin sets the largest size of a zip file in a backup from ';

	/** A larger backup keeps zip files of 50 MB, so that they do not become too many. */
	const MANY = 5 * GB_IN_BYTES;
	// end of lane whole.

	/** The file of nameless(), for the short moment in which it has a name. */
	const TMP = '/guardngin-space-new.tmp';

	/** Is the proof running with a file that keeps its name? @var bool */
	private static $open = false;

	/**
	 * What is known about the last try.
	 *
	 * @return array Empty = none.
	 */
	private static function state() {
		$s = get_option( self::STATE );
		return is_array( $s ) && isset( $s['time'] ) ? $s + array( 'was' => 0, 'own' => true, 'keep' => array(), 'end' => 0, 'bad' => '', 'lost' => false ) : array();
	}

	/**
	 * lane solved: the same, but nobody waits for ever. A try that got no end is over some days after its time, unless UpdraftPlus is still
	 * working. It is not written down: look() and opened() still say how it went.
	 *
	 * @return array See state().
	 */
	private static function so_far() {
		$s = self::state();
		if ( $s && ! $s['end'] && time() > $s['time'] + self::LIMIT && ! self::is_running() ) {
			$s = array( 'end' => $s['time'] + self::LIMIT, 'bad' => 'GuardNgin could not find out whether the new one is good.' ) + $s;
		}
		return $s;
	}

	/** lane solved: is a new backup on its way, or not looked at yet? @return bool */
	public static function runs() {
		$s = self::so_far();
		return $s && ! $s['end'];
	}

	/**
	 * Keep it, or forget it.
	 *
	 * @param array $s State, empty = forget.
	 */
	private static function save( $s ) {
		$s ? update_option( self::STATE, $s, false ) : delete_option( self::STATE );
	}

	/**
	 * A point that says that there is no good backup: does GuardNgin do something about it by itself first?
	 *
	 * @param array $item Item with the status ask.
	 * @param bool  $fast lane 156: something waits for it that goes by day too.
	 * @return array Item: fix = a new backup starts by itself, info = it is on its way, ask = a person is needed.
	 */
	public static function judge( $item, $fast = false ) {
		if ( GuardNgin_Site::readonly() || ! self::can() ) {
			return $item;
		}
		$then = $fast ? 'Then GuardNgin looks whether it is good. ' : 'The next night GuardNgin looks whether it is good. ';
		$s    = self::so_far(); // lane solved
		if ( $s && ! $s['end'] ) {
			return array( 'status' => 'info', 'detail' => ( $s['own'] ? 'GuardNgin lets UpdraftPlus make a new backup: ' : 'UpdraftPlus makes the next backup by itself: ' ) . self::when( $s['time'] ) . '. ' . $then . $item['detail'] ) + $item;
		}
		// lane whole: two in a row in which files are missing. A third one would be the same, and it takes space. So no more by itself until there is a
		// complete one, whoever has it made.
		$twice = $s && $s['end'] && $s['lost'] && self::is_last_bad( true );
		if ( $twice || ( $s && $s['own'] && $s['end'] > time() - self::AGAIN ) ) {
			return array( 'detail' => 'GuardNgin has tried it with a new backup already (' . self::when( $s['time'] ) . '). ' . $s['bad'] . ' ' . $item['detail'] ) + $item;
		}
		if ( self::is_running() ) {
			// Such as the first one of a new UpdraftPlus: on a large website it is still at work when the round begins.
			return array( 'status' => 'info', 'detail' => 'UpdraftPlus is making a backup at the moment. ' . trim( $then ) ) + $item;
		}
		$no = self::space();
		if ( $no ) {
			return array( 'detail' => $no . ' ' . $item['detail'] ) + $item;
		}
		return array( 'status' => 'fix', 'fix' => self::FIX, 'detail' => 'GuardNgin lets UpdraftPlus make a new one ' . ( $fast ? 'now' : 'at night' ) . ', and then looks whether it is good. ' . $item['detail'] ) + $item;
	}

	/**
	 * A time for a person.
	 *
	 * @param int $time Time.
	 * @return string
	 */
	private static function when( $time ) {
		return wp_date( 'Y-m-d H:i', $time );
	}

	/**
	 * Is UpdraftPlus loaded, with the parts that are used here?
	 *
	 * @return bool
	 */
	public static function can() {
		return has_action( self::CALL ) && is_callable( array( 'UpdraftPlus_Backup_History', 'get_history' ) ) && is_callable( array( 'UpdraftPlus_Backup_History', 'save_history' ) );
	}

	/**
	 * Is UpdraftPlus making a backup at the moment? Between its requests it has a timer. That one has values of its own (the number of the
	 * next request and the name of the backup), so wp_next_scheduled() without them never finds it.
	 *
	 * @param int $old So many seconds late, and it is no sign of life any more.
	 * @return bool
	 */
	public static function is_running( $old = DAY_IN_SECONDS ) {
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			if ( is_array( $hooks ) && isset( $hooks['updraft_backup_resume'] ) && $time > time() - $old ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Bytes that a new backup needs, as far as the older ones show it.
	 *
	 * @return int 0 = there is none to compare with.
	 */
	private static function size() {
		$size = wp_list_pluck( GuardNgin_Backup_Known::sets(), 'size' );
		return (int) ( 1.2 * ( $size ? max( $size ) : 0 ) );
	}

	/**
	 * Is there enough space in this account? A hosting company often gives an account less than the disk has, and PHP cannot ask for that
	 * number. So a file has to become as large as the backup, see prove().
	 *
	 * @return bool|null False = no. Null = nobody can see it.
	 */
	private static function room() {
		$size = self::size();
		$most = $size ? min( $size, self::PROOF ) : self::PROOF;
		self::sweep();
		$dir = wp_get_upload_dir()['basedir'];
		// The file is there: the work with the old pictures measures at this moment.
		if ( ! wp_is_writable( $dir ) || GuardNgin_Sight::is_file( $dir . GuardNgin_Old_Pictures::TMP ) ) {
			return null;
		}
		$n = self::prove( $dir, $most );
		return false === $n ? false : ( $size && $n >= $size ? true : null );
	}

	/**
	 * Can a file become so large? It is gone the moment PHP ends, also when PHP is killed.
	 *
	 * @param string $dir  Folder in this account.
	 * @param int    $most Bytes.
	 * @return int|false Bytes, less when the disk is too slow. False = there is not enough space.
	 */
	private static function prove( $dir, $most ) {
		$f = self::nameless( $dir );
		if ( ! $f ) {
			// Here the file keeps its name until the end. When PHP stops with an error it goes too, and when PHP is killed sweep() takes it
			// away. First the timer for that, then the work.
			if ( ! wp_next_scheduled( GuardNgin_Clock::FIX_OPEN ) ) {
				wp_schedule_single_event( time() + 3 * MINUTE_IN_SECONDS, GuardNgin_Clock::FIX_OPEN );
			}
			register_shutdown_function( array( __CLASS__, 'stopped' ) );
			self::$open = true;
			$n          = GuardNgin_Old_Pictures::prove( $most, $most, self::TIME, self::TIME );
			self::$open = false;
			return $n;
		}
		$disk = GuardNgin_Old_Pictures::$disk; // For tests.
		$part = random_bytes( MB_IN_BYTES / 4 );
		$now  = static function () use ( $disk ) {
			return $disk ? $disk->now() : microtime( true );
		};
		$end  = $now() + self::TIME;
		$n    = 0;
		$ok   = true;
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- the size is compared.
		while ( $ok && $n < $most && $now() < $end ) {
			$ok = $disk ? $disk->write( $f, $part ) : strlen( $part ) === @fwrite( $f, $part );
			$n += strlen( $part );
		}
		$ok = $ok && @fflush( $f ) && fstat( $f )['size'] === $n;
		$ok = @fclose( $f ) && $ok;
		// phpcs:enable
		return $ok ? $n : false;
	}

	/**
	 * An open file whose name is deleted already. The server counts its space all the same, and has it back as soon as PHP ends.
	 *
	 * @param string $dir Folder.
	 * @return resource|null Empty file. Null = that does not work here.
	 */
	private static function nameless( $dir ) {
		if ( ! GuardNgin_Sight::can( 'fopen', 'unlink', 'fwrite', 'fflush', 'fstat', 'ftruncate' ) ) {
			return null;
		}
		$file = $dir . self::TMP;
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- each step is looked at.
		@unlink( $file ); // PHP was killed in this short moment before.
		$f = @fopen( $file, 'xb' );
		if ( ! $f ) {
			return null;
		}
		$gone = @unlink( $file );
		clearstatcache( true, $file );
		// Does a file without a name grow here?
		if ( $gone && ! file_exists( $file ) && 1 === @fwrite( $f, 'x' ) && @fflush( $f ) && 1 === fstat( $f )['size'] && @ftruncate( $f, 0 ) && rewind( $f ) ) {
			return $f;
		}
		fclose( $f );
		@unlink( $file );
		// phpcs:enable
		return null;
	}

	/** PHP stops, perhaps with an error in the middle of prove(). */
	public static function stopped() {
		if ( self::$open ) {
			self::$open = false;
			GuardNgin_Old_Pictures::release();
		}
	}

	/**
	 * Is there clearly not enough space for one more backup? This is the number of the whole disk, see room().
	 *
	 * @return string Empty = nobody knows of a problem. UpdraftPlus itself looks at nothing else.
	 */
	private static function space() {
		$free = GuardNgin_Sight::can( 'disk_free_space' ) ? GuardNgin_Sight::ask( 'disk_free_space', GuardNgin_Tools::updraft_dir() ) : null;
		$need = self::size() + self::SPARE;
		return $free && $free < $need ? 'GuardNgin did not start a new backup by itself: it needs about ' . GuardNgin_Tools::mb( $need ) . ', and the server has ' . GuardNgin_Tools::mb( $free ) . ' left.' : '';
	}

	/**
	 * When does UpdraftPlus make a complete backup by itself? Only when files and database come together.
	 *
	 * @param int $soon Within so many seconds.
	 * @return int 0 = not soon.
	 */
	private static function planned( $soon ) {
		$every = get_option( 'updraft_interval', 'manual' );
		$next  = 'manual' !== $every && get_option( 'updraft_interval_database', $every ) === $every ? (int) wp_next_scheduled( 'updraft_backup' ) : 0;
		return $next && $next < time() + $soon ? max( $next, time() ) : 0;
	}

	/**
	 * The fix.
	 *
	 * @param bool $auto By itself, not after a click.
	 * @return array ok, message.
	 */
	public static function start( $auto ) {
		$no = static function ( $why ) {
			return array( 'ok' => false, 'message' => $why, 'later' => true );
		};
		if ( ! self::can() ) {
			return $no( 'UpdraftPlus is not ready, so no backup was started.' );
		}
		$s = self::so_far(); // lane solved
		if ( $s && ! $s['end'] ) {
			return array( 'ok' => true, 'message' => 'A new backup is on its way already: ' . self::when( $s['time'] ) . '. GuardNgin looks at it in the night after that.' );
		}
		if ( self::is_running() ) {
			return $no( 'UpdraftPlus is making a backup at the moment, so GuardNgin did not start another one.' );
		}
		$no_space = self::space();
		if ( $no_space ) {
			return $no( $no_space );
		}
		// Its own one was tried already and did not help: then not that one again.
		$fast = class_exists( 'GuardNgin_Goes', false ) && GuardNgin_Goes::waits_for_backup(); // lane 156
		$then = $fast ? '. GuardNgin looks at it right after that.' : '. GuardNgin looks at it in the night after that.';
		$at   = $s && ! $s['own'] ? 0 : self::planned( $fast ? self::HURRY : self::SOON );
		$room = $at ? true : ( GuardNgin_Backup_Space::lack() ? false : self::room() ); // UpdraftPlus makes its own one anyway. lane backup: lack().
		if ( false === $room ) {
			// Noted as a try that did not help, so the point asks a person, and nobody measures again every night.
			self::save( array( 'time' => time(), 'was' => (int) GuardNgin_Backup_Known::last_complete(), 'own' => true, 'end' => time(), 'bad' => 'There is not enough space left for it in this hosting account.' ) + $s );
			return $no( 'GuardNgin did not start a new backup by itself: there is not enough space left for it in this hosting account.' );
		}
		$todo = self::older();
		$keep = array_values( array_unique( array_merge( $s ? $s['keep'] : array(), $todo ) ) );
		// First the note: when PHP stops after the marks, somebody must know whose they are.
		self::save( array( 'time' => time(), 'keep' => $keep, 'end' => time() - self::AGAIN + DAY_IN_SECONDS, 'bad' => 'It was stopped before it began.' ) );
		if ( ! self::keep( $todo ) ) {
			self::save( $s );
			return $no( 'UpdraftPlus did not keep the mark for the older backups, so no new one was started: it could have pushed out the last good one.' );
		}
		self::smaller(); // lane whole
		$args = array( array( 'nocloud' => false ) );
		$next = $at ? 0 : (int) wp_next_scheduled( self::CALL, $args );
		$time = $next ? $next : ( $auto && ! $fast && ! GuardNgin_Clock::is_quiet() ? GuardNgin_Clock::next() : time() );
		$new  = array( 'time' => $at ? $at : $time, 'was' => (int) GuardNgin_Backup_Known::last_complete(), 'own' => ! $at, 'keep' => $keep, 'end' => 0, 'bad' => '' );
		self::save( $new );
		if ( GuardNgin_Lock::fresh( self::STATE ) !== $new ) {
			return $no( 'The database did not keep a note of GuardNgin, so no backup was started.' );
		}
		if ( $at ) {
			return array( 'ok' => true, 'message' => 'UpdraftPlus makes the next backup by itself: ' . self::when( $at ) . $then );
		}
		if ( ! $next && false === wp_schedule_single_event( $new['time'], self::CALL, $args ) ) {
			self::save( array( 'end' => time(), 'bad' => 'WordPress could not plan it.' ) + $new );
			return $no( 'WordPress could not plan the new backup.' );
		}
		return array( 'ok' => true, 'message' => 'UpdraftPlus makes a new backup: ' . self::when( $new['time'] ) . $then . ' Older backups that are complete stay until then.' . ( $room || null !== GuardNgin_Backup_Space::state()['quota'] ? '' : ' GuardNgin cannot see how much space is left for it in this hosting account.' ) );
	}

	/**
	 * Complete older backups that UpdraftPlus may delete when a new one comes.
	 *
	 * @return int[] Times.
	 */
	private static function older() {
		$list = UpdraftPlus_Backup_History::get_history();
		$out  = array();
		foreach ( GuardNgin_Backup_Known::sets() as $time => $set ) {
			if ( $set['complete'] && isset( $list[ $time ] ) && empty( $list[ $time ]['always_keep'] ) ) {
				$out[] = $time;
			}
		}
		return $out;
	}

	/**
	 * Mark them in UpdraftPlus, so that the new one pushes none of them out.
	 *
	 * @param int[] $times Times.
	 * @return bool Were the marks kept?
	 */
	public static function keep( $times ) {
		if ( ! $times ) {
			return true;
		}
		$list = UpdraftPlus_Backup_History::get_history();
		foreach ( $times as $time ) {
			$list[ $time ]['always_keep'] = true;
		}
		UpdraftPlus_Backup_History::save_history( $list );
		$now = GuardNgin_Lock::fresh( 'updraft_backup_history' );
		foreach ( $times as $time ) {
			if ( empty( $now[ $time ]['always_keep'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Take only the marks of GuardNgin away again.
	 *
	 * @param int[] $times Times.
	 */
	public static function let_go( $times ) {
		if ( ! $times || ! self::can() ) {
			return;
		}
		$list = UpdraftPlus_Backup_History::get_history();
		$n    = 0;
		foreach ( $times as $time ) {
			if ( ! empty( $list[ $time ]['always_keep'] ) ) {
				unset( $list[ $time ]['always_keep'] );
				++$n;
			}
		}
		$n && UpdraftPlus_Backup_History::save_history( $list );
	}

	/**
	 * GuardNgin is switched off, and nobody looks at the new backup any more: it does not start, and UpdraftPlus decides again how
	 * many it keeps. While UpdraftPlus is working on it the marks stay: that backup could push out the last good one.
	 */
	public static function release() {
		GuardNgin_Backup_Smaller::release();
		$s = self::state();
		if ( ! $s ) {
			return;
		}
		$s['own'] && ! $s['end'] && wp_clear_scheduled_hook( self::CALL, array( array( 'nocloud' => false ) ) );
		if ( ! $s['end'] && self::is_running() ) {
			return;
		}
		self::let_go( $s['keep'] );
		self::save( array() );
	}

	/**
	 * PHP can be killed in room(). Where its file had a name it is still there, and it is large. Every timer of GuardNgin looks for it. A
	 * new one can belong to a process that works at this moment.
	 */
	public static function sweep() {
		$file = wp_get_upload_dir()['basedir'] . GuardNgin_Old_Pictures::TMP;
		if ( ! GuardNgin_Site::readonly() && GuardNgin_Sight::is_file( $file ) && GuardNgin_Sight::ask( 'filemtime', $file ) < time() - 2 * MINUTE_IN_SECONDS ) {
			GuardNgin_Old_Pictures::release();
		}
	}

	/**
	 * lane whole: is the newest backup no good one, as far as GuardNgin has looked? Damaged, or its run died and parts are missing. Not one that
	 * is only half a backup because files and database have two schedules.
	 *
	 * @param bool $lost  Only when files of the website are missing in it.
	 * @param int  $since Only when it is not older than this.
	 * @return bool
	 */
	public static function is_last_bad( $lost = false, $since = 0 ) {
		$sets = GuardNgin_Backup_Known::sets();
		$set  = current( $sets ); // The newest one comes first.
		return $set && ( $set['names']['lost'] || ( ! $lost && ! $set['complete'] && ! GuardNgin_Backup_Space::half( $set ) ) ) && key( $sets ) >= $since;
	}

	/**
	 * How large may a zip be, in MB? The standard, or the small one where GuardNgin has found a reason for it.
	 *
	 * @return int
	 */
	public static function split() {
		return max( defined( 'UPDRAFTPLUS_SPLIT_MIN' ) ? (int) UPDRAFTPLUS_SPLIT_MIN : 0, get_option( self::SMALL ) || self::was_small() ? self::LESS : self::ZIP );
	}

	/**
	 * Before 1.7.3 only a line in History said that the small number is from GuardNgin.
	 *
	 * @return bool
	 */
	private static function was_small() {
		if ( self::LESS !== (int) GuardNgin_Lock::fresh( self::SPLIT, self::USUAL ) ) {
			return false;
		}
		foreach ( GuardNgin_Events::all( 0, 0 ) as $e ) {
			if ( isset( $e['title'] ) && 0 === strpos( $e['title'], self::SAYS ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * lane whole: two runs of UpdraftPlus wrote at the same time. It starts a new run when the one before gives no sign, and there is no sign while
	 * a zip is closed: PHP writes the whole zip once more for each portion. Nothing else in UpdraftPlus limits that, only the size of a zip. So
	 * smaller ones, as its own setting says it.
	 */
	private static function smaller() {
		$sets = GuardNgin_Backup_Known::sets();
		$lost = $sets ? current( $sets )['names']['lost'] : array();
		if ( ! GuardNgin_Backup_Names::crossed( $lost ) || is_multisite() ) {
			return;
		}
		$is = (int) GuardNgin_Lock::fresh( self::SPLIT, self::USUAL );
		current( $sets )['size'] > self::MANY || update_option( self::SMALL, 1, false ); // First the note: the standard is the small one now.
		$to = self::split();
		if ( $is <= $to ) {
			return;
		}
		// First the line: when PHP is killed in between, the next try says it again, and never is there a change without a line.
		GuardNgin_Events::add( 'fix', self::FIX, 'info', self::SAYS . $is . ' MB to ' . $to . ' MB. Two runs of UpdraftPlus wrote at the same time, and that happens when a large zip takes long. The number is in UpdraftPlus > Settings.', array( 'ok' => true ) );
		update_option( self::SPLIT, $to );
	}

	/**
	 * lane whole: the newest backup is no good one. Then the last good one stays, also when UpdraftPlus is told to keep only a few, or when no new
	 * one can start. The mark goes with the next good backup, see opened(). Asked in each check, and right before UpdraftPlus begins.
	 */
	public static function hold() {
		if ( GuardNgin_Site::readonly() || ! self::can() || self::is_running() || ! self::is_last_bad() ) {
			return;
		}
		$last = GuardNgin_Backup_Known::last_complete();
		$list = UpdraftPlus_Backup_History::get_history();
		if ( ! $last || ! isset( $list[ $last ] ) || ! empty( $list[ $last ]['always_keep'] ) ) {
			return;
		}
		$s         = self::state();
		$s         = $s ? $s : array( 'time' => time(), 'was' => $last, 'own' => true, 'keep' => array(), 'end' => time() - self::AGAIN, 'bad' => '' );
		$s['keep'] = array_values( array_unique( array_merge( $s['keep'], array( $last ) ) ) );
		self::save( $s ); // First the note whose mark it is.
		self::keep( array( $last ) );
	}

	/**
	 * Did a new backup come at all? Before the points of the check are made.
	 */
	public static function look() {
		self::sweep();
		GuardNgin_Site::readonly() || get_option( self::SMALL ) || ! self::was_small() || update_option( self::SMALL, 1, false ); // History does not keep its lines for ever.
		self::hold(); // lane whole
		$s = self::state();
		if ( ! $s || $s['end'] || GuardNgin_Site::readonly() || time() < $s['time'] + self::WAIT || GuardNgin_Backup_Known::last_complete() > $s['was'] ) {
			return;
		}
		if ( self::is_running() && time() < $s['time'] + 3 * DAY_IN_SECONDS ) {
			return; // UpdraftPlus is still working on it.
		}
		if ( self::is_last_bad( true, $s['time'] - MINUTE_IN_SECONDS ) ) { // lane whole
			self::end( array( 'lost' => true ) + $s, 'Files of the website are missing in the new one too.' );
			return;
		}
		self::end( $s, $s['own'] ? 'No complete backup came of it.' : 'The planned backup of UpdraftPlus did not become complete.' );
	}

	/**
	 * It did not help. The marks stay: the older backups are the only good ones.
	 *
	 * @param array  $s   State.
	 * @param string $bad Why.
	 */
	private static function end( $s, $bad ) {
		self::save( array( 'end' => time(), 'bad' => $bad ) + $s );
		GuardNgin_Fixes::finish( self::FIX, false, $bad . ( $s['own'] || $s['lost'] ? ' A person has to look at UpdraftPlus.' : ' GuardNgin starts one itself.' ) );
	}

	/**
	 * The newest complete backup was opened. Is it the new one?
	 *
	 * @param int  $time Its time.
	 * @param bool $good Not damaged, as far as anybody can see.
	 */
	public static function opened( $time, $good ) {
		$s = self::state();
		if ( ! $s || GuardNgin_Site::readonly() || $time <= $s['was'] ) {
			return;
		}
		if ( $good ) {
			self::let_go( $s['keep'] );
			self::save( array() );
			GuardNgin_Fixes::finish( self::FIX, true, 'There is a new complete backup, from ' . self::when( $time ) . '.' );
		} elseif ( ! $s['end'] ) {
			self::end( $s, 'The new backup is damaged too.' );
		}
	}
}
