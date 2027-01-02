<?php
/**
 * Old files in the folder of UpdraftPlus that it does not list any more, such as backups from before its list was lost. It never deletes
 * them, and nobody sees them. Some websites have them from years ago.
 *
 * GuardNgin deletes them by itself as soon as they are of no use any more. There is no copy of them and no Undo, so every rule below has to
 * say yes, for all files together and once more right before each file:
 * - the newest backup in the list has the database, the plugins, the themes and the uploads, GuardNgin has opened it, and nothing is wrong with it,
 * - no backup and no restore is running, and GuardNgin does not suspect a break-in: then an old file can be evidence,
 * - the folder is one of this website, and not one that it shares with a copy of itself,
 * - the file has exactly a name that UpdraftPlus gives, with the name of this website as it stands in the files of the list,
 * - it is a file and no link, its backup is not in the list, and it is older than the oldest one there and older than 30 days,
 * - it is from more than 90 days before GuardNgin came. The last state from before its clean-up is often there only once.
 * Backups of other plugins have other names. They stay.
 *
 * When a rule says no, the files stay, and only our team reads why.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-backup-known.php';

/**
 * Class GuardNgin_Backup_Old
 */
class GuardNgin_Backup_Old {

	/** The line in History, and the fact for our team. */
	const ID = 'backup-old-files';

	/**
	 * Option, only there while files are deleted: time, files (name => size, time). When PHP is killed in the middle, the next check reads in it
	 * what was deleted already. Before 1.7.3 the files that a person had read about were in it, without these two names.
	 */
	const PLAN = 'guardngin_backup_old';

	/** Days. A younger file can belong to a backup that is not in the list yet. */
	const AGE = 30;

	/**
	 * Days before GuardNgin came, and the day of its first version. No website had it before that day. What GuardNgin knows of its own first day
	 * can be too late: old lines of History go, and it can have been deleted and installed again. So the earlier one of both counts.
	 */
	const BEFORE = 90;
	const BORN   = '2026-12-30';

	/** So many files at a time, the oldest first, and so many seconds. The next check goes on. */
	const MOST    = 200;
	const SECONDS = 5;

	/** All of them must be in the newest backup. The other files of wp-content are only in it where they are needed: GuardNgin_Standard_Updraft. */
	const PARTS = array( 'db', 'plugins', 'themes', 'uploads' );

	/** How UpdraftPlus names its files: time, name of the website, code of the backup, part, number. Nothing else, and small letters. */
	const NAME = '~^backup_(\d{4})-(\d\d)-(\d\d)-(\d\d)(\d\d)_([^/\\\\]{1,100})_([0-9a-f]{12})-(?:(?:plugins|themes|uploads|others|mu-plugins|wpcore|more)\d{0,4}\.zip|db\d{0,3}\.gz(?:\.crypt)?)$~D';

	/** For tests: is called with the name of each file, before the last questions and right after it is gone. @var callable|null */
	public static $pause = null;

	/** The newest backup in the list has to be opened first. That is no fact for our team: the next check does it. */
	const LATER = 'later';

	/**
	 * Is there something to delete, and does nothing stop it? GuardNgin_Fixes::old_backups() asks it, at the end of the repairs of a round.
	 *
	 * @return bool
	 */
	public static function waits() {
		return '' === self::why_not() && self::files();
	}

	/** The work has its line in History. */
	public static function done() {
		delete_option( self::PLAN );
		GuardNgin_Backup_Space::again();
	}

	/**
	 * The note of files that are deleted at the moment.
	 *
	 * @return array Empty = there is none. See PLAN.
	 */
	public static function plan() {
		$is = GuardNgin_Lock::fresh( self::PLAN );
		return isset( $is['time'], $is['files'] ) && is_array( $is['files'] ) ? $is : array();
	}

	/**
	 * The fix: delete the files, and count also those that a killed request has deleted.
	 *
	 * @return array ok, message. none = there was nothing to do.
	 */
	public static function delete() {
		$none = array( 'ok' => false, 'none' => true, 'message' => 'Nothing was deleted.' );
		$plan = self::plan();
		$can  = '' === self::why_not();
		if ( ! $plan ) {
			$plan = array( 'time' => time(), 'files' => $can ? array_slice( self::files(), 0, self::MOST, true ) : array() );
			// First the note: what is gone after this is counted, also when PHP is killed.
			$plan['files'] && update_option( self::PLAN, $plan, false );
			if ( ! $plan['files'] || self::plan() !== $plan ) {
				return $none; // Nothing is old, or the database did not take the note.
			}
		}
		$until = microtime( true ) + self::SECONDS;
		$gone  = array();
		$stop  = ! $can;
		foreach ( $plan['files'] as $name => $f ) {
			$file = self::folder() . '/' . $name;
			clearstatcache( true, $file );
			if ( ! GuardNgin_Sight::gone( $file ) ) {
				self::$pause && call_user_func( self::$pause, $name );
				// Everything once more, with what is in the database at this moment.
				if ( $stop || microtime( true ) > $until || '' !== self::why_not() ) {
					$stop = true;
					continue;
				}
				$now = self::files();
				if ( ! isset( $now[ $name ] ) || $now[ $name ] !== $f ) {
					continue; // It is listed again, or it is another file now.
				}
				@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- not wp_delete_file(): a plugin can change the name there.
				clearstatcache( true, $file );
				self::$pause && call_user_func( self::$pause, '' );
			}
			if ( GuardNgin_Sight::gone( $file ) ) {
				$gone[ $name ] = $f[0];
			}
		}
		if ( ! $gone ) {
			return $none;
		}
		$n     = count( $gone );
		$first = self::day( (string) key( $gone ) );
		end( $gone );
		$last = self::day( (string) key( $gone ) );
		$new  = '' === self::why_not() ? max( array_keys( self::listed() ) ) : 0;
		return array( 'ok' => true, 'message' => 'Deleted ' . $n . ( 1 === $n ? ' old backup file, ' : ' old backup files, ' ) . GuardNgin_Tools::mb( array_sum( $gone ) ) . ', from ' . ( $first === $last ? $first : $first . ' to ' . $last ) . '. UpdraftPlus did not list ' . ( 1 === $n ? 'it' : 'them' ) . ' any more.' . ( $new ? ' The newest complete backup is from ' . wp_date( 'j F Y', $new ) . ' and stays.' : '' ) );
	}

	/**
	 * What stops everything? Asked before the work, and again right before each file.
	 *
	 * @return string For our team. LATER = the next check knows more. Empty = nothing.
	 */
	private static function why_not() {
		if ( is_multisite() ) {
			return 'This is a network of websites.';
		}
		if ( ! GuardNgin_Sight::can( 'filesize', 'filemtime', 'realpath', 'unlink' ) || '' === self::folder() ) {
			return 'The folder of the backups is not in the folder wp-content of this website, or PHP may not look at it.';
		}
		if ( ! GuardNgin_Sight::ask( 'is_writable', self::folder() ) ) {
			return 'PHP may not delete anything in the folder of the backups.';
		}
		$list = self::listed();
		$sets = GuardNgin_Backup_Known::sets();
		$new  = $list ? max( array_keys( $list ) ) : 0;
		if ( ! $new || ! isset( $sets[ $new ] ) ) {
			return 'UpdraftPlus lists no backup, so these can be the only ones.';
		}
		foreach ( self::PARTS as $part ) {
			if ( empty( $list[ $new ][ $part ] ) ) {
				return 'The newest backup does not have all parts.';
			}
		}
		if ( ! $sets[ $new ]['complete'] || $sets[ $new ]['dark'] || $sets[ $new ]['wrong'] || $sets[ $new ]['names']['lost'] ) {
			return 'The newest backup is not complete.';
		}
		if ( $sets[ $new ]['names']['open'] ) {
			return self::LATER;
		}
		$look = get_option( GuardNgin_Backup_Look::STATE );
		if ( ! isset( $look['time'], $look['items'] ) || $look['time'] !== $new ) {
			return self::LATER;
		}
		if ( 'ok' !== implode( array_column( wp_list_filter( $look['items'], array( 'id' => 'backup-opens' ) ), 'status' ) ) ) {
			return 'GuardNgin could not open the whole newest backup.';
		}
		GuardNgin_Lock::fresh( 'cron' );
		if ( GuardNgin_Backup_New::is_running() ) {
			return self::LATER;
		}
		if ( GuardNgin_Lock::fresh( 'updraft_restore_in_progress' ) ) {
			return 'UpdraftPlus is bringing a backup back, or it stopped in the middle of that.';
		}
		$alarm = GuardNgin_Clean_Proof::alarm( true );
		return GuardNgin_Clean_Proof::UNKNOWN === $alarm ? self::LATER : $alarm;
	}

	/**
	 * The list of UpdraftPlus, as it is in the database now.
	 *
	 * @return array Time => entry.
	 */
	private static function listed() {
		$list = GuardNgin_Lock::fresh( 'updraft_backup_history' );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $time => $b ) {
			is_numeric( $time ) && is_array( $b ) && $out[ (int) $time ] = $b;
		}
		return $out;
	}

	/**
	 * The folder of the backups, when it belongs to this website alone. A copy of the website has a copy of its settings too: when the whole path
	 * stands there, it is the folder of the other one.
	 *
	 * @return string Real path, empty = no.
	 */
	private static function folder() {
		$dir  = GuardNgin_Sight::ask( 'realpath', GuardNgin_Tools::updraft_dir() );
		$home = GuardNgin_Sight::ask( 'realpath', WP_CONTENT_DIR );
		return is_string( $dir ) && is_string( $home ) && 0 === strpos( $dir, $home . '/' ) ? $dir : '';
	}

	/**
	 * The files that may go.
	 *
	 * @return array Name => size, time. The oldest first.
	 */
	private static function files() {
		return self::sorted()['old'];
	}

	/**
	 * All files that UpdraftPlus does not list and that are older than AGE.
	 *
	 * @return array old = they may go. other = they stay: the name of another website, or not old enough. Both name => size, time.
	 */
	private static function sorted() {
		$out  = array( 'old' => array(), 'other' => array() );
		$dir  = self::folder();
		$list = self::listed();
		if ( '' === $dir || ! $list ) {
			return $out;
		}
		$known = strtolower( serialize( $list ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- only to look for a name in it.
		$sites = array();
		foreach ( $list as $b ) {
			foreach ( GuardNgin_Backup_Look::files( $b ) as $one ) {
				if ( preg_match( self::NAME, $one[1], $m ) ) {
					$sites[ $m[6] ] = true;
				}
			}
		}
		$old   = time() - self::AGE * DAY_IN_SECONDS;
		$came  = min( GuardNgin_Backup_Smaller::first(), (int) strtotime( self::BORN . ' 00:00 UTC' ) ) - self::BEFORE * DAY_IN_SECONDS;
		$first = min( $old, $came, min( array_keys( $list ) ) ) - DAY_IN_SECONDS; // The name has the time of the website, and somebody can have changed its time zone.
		foreach ( GuardNgin_Sight::names( $dir ) as $name ) {
			$name = (string) $name;
			$file = $dir . '/' . $name;
			if ( ! preg_match( self::NAME, $name, $m ) || false !== strpos( $known, $m[7] ) || false !== GuardNgin_Sight::ask( 'is_link', $file ) || ! GuardNgin_Sight::is_file( $file ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				continue;
			}
			clearstatcache( true, $file );
			$size = GuardNgin_Sight::ask( 'filesize', $file );
			$time = GuardNgin_Sight::ask( 'filemtime', $file );
			$made = gmmktime( (int) $m[4], (int) $m[5], 0, (int) $m[2], (int) $m[3], (int) $m[1] );
			// The time of the file can be newer, such as after the website was moved. So it may stop a deletion only for the 30 days.
			if ( is_int( $size ) && is_int( $time ) && $time < $old && $made < $old ) {
				$out[ isset( $sites[ $m[6] ] ) && $made < $first ? 'old' : 'other' ][ $name ] = array( $size, $time );
			}
		}
		ksort( $out['old'], SORT_STRING ); // The name begins with the date.
		return $out;
	}

	/**
	 * How much space do they take, those that stay too?
	 *
	 * @return int MB.
	 */
	public static function size() {
		return (int) round( array_sum( array_map( static function ( $files ) {
			return array_sum( array_column( $files, 0 ) );
		}, self::sorted() ) ) / MB_IN_BYTES );
	}

	/**
	 * For our team, and for nobody else: files that stay, and why.
	 *
	 * @return array Id => title, text. Empty = nothing stays.
	 */
	public static function facts() {
		$all = self::sorted();
		$why = self::why_not();
		$n   = count( $all['other'] ) + ( '' === $why || self::LATER === $why ? 0 : count( $all['old'] ) );
		if ( ! $n ) {
			return array();
		}
		$say = array( 'They take ' . GuardNgin_Tools::mb( array_sum( array_column( $all['old'], 0 ) ) + array_sum( array_column( $all['other'], 0 ) ) ) . '.' );
		if ( '' !== $why && self::LATER !== $why && $all['old'] ) {
			$say[] = 'GuardNgin does not delete them: ' . $why;
		}
		if ( $all['other'] ) {
			$say[] = count( $all['other'] ) . ' of them stay in any case: they have the name of another website, or they are not older than every backup in the list, or they are from less than ' . self::BEFORE . ' days before GuardNgin came.';
		}
		return array( self::ID => array( 'Old backup files that UpdraftPlus does not list any more: ' . $n, implode( ' ', $say ) ) );
	}

	/**
	 * The day in the name of a file, for a person.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function day( $name ) {
		return gmdate( 'j F Y', (int) strtotime( substr( $name, 7, 10 ) . ' 12:00 UTC' ) );
	}
}
