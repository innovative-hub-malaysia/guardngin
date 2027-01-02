<?php
/**
 * Is a part of the newest backup suddenly much smaller than in the complete one before it? Then somebody cleaned up, or something is lost.
 *
 * GuardNgin cleans up itself, above all in its first weeks on a website. Then a small backup is good news, and a person who reads "much
 * smaller" only wonders. So:
 * - Each part is compared for itself (plugins, themes, uploads, other files, database), and GuardNgin's own work explains only the part
 *   that it touched, and only as many bytes as it really took away. The copies of that work say how many.
 * - In the first 30 days of GuardNgin on a website no person there reads anything of it. Our team does, always.
 * - The older complete backup stays meanwhile: 30 days after something was lost that nobody can explain, and through the first 30 days.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Backup_Smaller
 */
class GuardNgin_Backup_Smaller {

	/** The point, and the fact for our team. */
	const ID = 'backup-smaller';

	/** Option: first = since when GuardNgin is on this website, kept = time of an older backup that has its mark from here => until, say = what was smaller then, parts = when GuardNgin last changed what is in the part "others". */
	const OPTION = 'guardngin_backup_smaller';

	/** Much smaller: less than half of it, and at least so much is gone. */
	const LOST = 2 * MB_IN_BYTES;

	/** Days: so long nobody on the website reads it, and so long the older backup stays. */
	const DAYS = 30;

	/** What GuardNgin took away is packed a little differently in the backup. */
	const ABOUT = 1.5;

	/**
	 * What is kept.
	 *
	 * @return array See OPTION.
	 */
	private static function state() {
		$s = get_option( self::OPTION );
		return ( is_array( $s ) ? $s : array() ) + array( 'first' => 0, 'kept' => array(), 'say' => '', 'parts' => 0 );
	}

	/** May nothing be written? @return bool */
	private static function readonly() {
		return defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY;
	}

	/**
	 * Keep it.
	 *
	 * @param array $s State.
	 */
	private static function save( $s ) {
		self::readonly() || update_option( self::OPTION, $s, false );
	}

	/**
	 * Since when is GuardNgin on this website? It did not write that down before 1.7.3. So the first time it takes the oldest trace of its own
	 * work, and from then on the day stands in the option.
	 *
	 * @return int Time.
	 */
	public static function first() {
		$s = self::state();
		if ( $s['first'] ) {
			return $s['first'];
		}
		$all = array( time() );
		// The events, and the options of GuardNgin_Fixes::log() and GuardNgin_Runner::history(): both are on a floor above this one.
		foreach ( array( GuardNgin_Events::all( 0, 0 ), get_option( 'guardngin_fix_log' ), get_option( 'guardngin_history' ) ) as $list ) {
			$all = array_merge( $all, is_array( $list ) ? array_column( $list, 'time' ) : array() );
		}
		$s['first'] = min( array_filter( array_map( 'intval', $all ) ) );
		self::save( $s );
		return $s['first'];
	}

	/** GuardNgin changes which files of wp-content are in a backup: one from before says nothing about the size of the part "others". */
	public static function parts_changed() {
		self::save( array( 'parts' => time() ) + self::state() );
	}

	/**
	 * Is this still the time in which GuardNgin puts the website in order?
	 *
	 * @return bool
	 */
	private static function is_new() {
		return self::first() > time() - self::DAYS * DAY_IN_SECONDS;
	}

	/**
	 * Look, and keep the older backup when that is right.
	 *
	 * @param array $sets See GuardNgin_Backup_Known::sets().
	 * @return array items = points for a person, facts = id => title, text: only for our team.
	 */
	public static function look( $sets ) {
		$new = self::is_new(); // Also on a day without anything else: this writes the first day down.
		$is  = self::compare( $sets );
		self::keep( $is, $new );
		$s   = self::state();
		$out = array( 'items' => array(), 'facts' => array() );
		if ( $is && $is['lost'] && ! $new ) {
			$out['items'][] = GuardNgin_Tools::item( self::ID, 'ask', 'The newest backup is much smaller than the one before', implode( '; ', $is['lost'] ) . '. The one before is from ' . wp_date( 'Y-m-d', $is['before'] ) . '. Did somebody clean up or delete much since then? Then all is well, and this point goes with the next backup. If nobody did, something is missing on the website or in the backup.' . ( isset( $s['kept'][ $is['before'] ] ) ? ' The older backup stays until ' . wp_date( 'Y-m-d', $s['kept'][ $is['before'] ] ) . '.' : '' ) );
			return $out;
		}
		$say = $is ? trim( ( $is['lost'] ? implode( '; ', $is['lost'] ) . '. Nothing in the work of GuardNgin explains this. ' : '' ) . ( $is['own'] ? implode( '; ', $is['own'] ) . '. GuardNgin has cleaned up there since then.' : '' ) . ' The one before is from ' . wp_date( 'Y-m-d', $is['before'] ) . '.' ) : $s['say'];
		$say && ( $is || $s['kept'] ) && $out['facts'][ self::ID ] = array( 'The newest backup is much smaller than the one before', $say . ( $s['kept'] ? ' UpdraftPlus keeps the older one until ' . wp_date( 'Y-m-d', max( $s['kept'] ) ) . '.' : '' ) );
		return $out;
	}

	/**
	 * Compare the newest complete backup with the complete one before it.
	 *
	 * @param array $sets See look().
	 * @return array|null before = time of the older one, lost = parts that nothing explains, ours = parts that GuardNgin's work explains, both in
	 *                    words. Null = nothing is much smaller.
	 */
	private static function compare( $sets ) {
		$good = array_keys( array_filter( wp_list_pluck( $sets, 'complete' ) ) );
		rsort( $good );
		if ( count( $good ) < 2 ) {
			return null;
		}
		$list = (array) get_option( 'updraft_backup_history', array() );
		$old  = self::sizes( (array) $list[ $good[1] ] );
		$less = array();
		foreach ( self::sizes( (array) $list[ $good[0] ] ) as $part => $size ) {
			if ( 'others' === $part && $good[1] <= self::state()['parts'] ) {
				continue;
			}
			if ( $size && ! empty( $old[ $part ] ) && $size < $old[ $part ] / 2 && $old[ $part ] - $size > self::LOST ) {
				$less[ $part ] = array( $size, $old[ $part ] );
			}
		}
		if ( ! $less ) {
			return null;
		}
		$took = self::took( $good[1] );
		$out  = array( 'before' => $good[1], 'lost' => array(), 'own' => array() );
		foreach ( $less as $part => $s ) {
			$why           = isset( $took[ $part ] ) && $s[1] - $s[0] <= self::ABOUT * $took[ $part ] + self::LOST ? 'own' : 'lost';
			$out[ $why ][] = GuardNgin_Backup_Look::NAMES[ $part ] . ' ' . GuardNgin_Tools::mb( $s[0] ) . ', before ' . GuardNgin_Tools::mb( $s[1] );
		}
		return $out;
	}

	/**
	 * Size of each part, all its files together.
	 *
	 * @param array $b Entry of UpdraftPlus.
	 * @return array Part => bytes, 0 = nobody knows.
	 */
	public static function sizes( $b ) {
		$out = array();
		foreach ( array_keys( GuardNgin_Backup_Look::NAMES ) as $part ) {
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
	 * How much did GuardNgin itself take away since then? It deletes nothing large without a copy of its own, and the packed copy is about as large
	 * as the same files in a backup.
	 *
	 * @param int $since Time of the older backup.
	 * @return array Part => bytes. A part that is not in it was not touched.
	 */
	private static function took( $since ) {
		global $wpdb;
		$jobs = array_filter( GuardNgin_Clean::jobs(), static function ( $job ) use ( $since ) {
			return ! empty( $job['gone'] ) && isset( $job['done'], $job['things'] ) && $job['done'] > $since;
		} );
		$rows = $jobs && GuardNgin_Clean_Copy::ready( false ) ? $wpdb->get_results( 'SELECT job, thing, SUM( LENGTH( data ) ) AS size FROM `' . GuardNgin_Clean_Copy::table() . '` GROUP BY job, thing', ARRAY_A ) : array(); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$thing = isset( $jobs[ $row['job'] ]['things'][ $row['thing'] ] ) ? $jobs[ $row['job'] ]['things'][ $row['thing'] ] : null;
			if ( $thing ) {
				$part         = 'folder' === $thing['kind'] ? self::part( (string) $thing['name'] ) : 'db';
				$out[ $part ] = ( isset( $out[ $part ] ) ? $out[ $part ] : 0 ) + (int) $row['size'];
			}
		}
		return $out;
	}

	/**
	 * In which part of a backup is this folder?
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function part( $path ) {
		$path = wp_normalize_path( $path ) . '/';
		foreach ( array( 'mu-plugins' => WPMU_PLUGIN_DIR, 'plugins' => WP_PLUGIN_DIR, 'themes' => get_theme_root(), 'uploads' => wp_get_upload_dir()['basedir'] ) as $part => $dir ) {
			if ( 0 === strpos( $path, trailingslashit( wp_normalize_path( $dir ) ) ) ) {
				return $part;
			}
		}
		return 'others';
	}

	// ---------------------------------------------------------------- The older backup stays.

	/**
	 * Mark the older backup for some days, and take the mark away after them.
	 *
	 * @param array|null $is  See compare().
	 * @param bool       $new See is_new().
	 */
	private static function keep( $is, $new ) {
		if ( self::readonly() || GuardNgin_Backup_New::is_running() || ! GuardNgin_Backup_New::can() ) {
			return; // UpdraftPlus writes its list at the moment.
		}
		$s    = self::state();
		$list = GuardNgin_Lock::fresh( 'updraft_backup_history' );
		$was  = $s;
		$bad  = GuardNgin_Backup_New::is_last_bad(); // Then it can be the last good one.
		foreach ( $s['kept'] as $time => $until ) {
			if ( ( $until < time() && ! $bad ) || ! isset( $list[ $time ] ) ) {
				GuardNgin_Backup_New::let_go( array( $time ) );
				unset( $s['kept'][ $time ] );
			}
		}
		// One more copy must fit. Where not even the usual number does, it would fill the account.
		$fits = GuardNgin_Backup_Space::state()['fits'];
		if ( $is && ( $is['lost'] || $new ) && isset( $list[ $is['before'] ] ) && empty( $list[ $is['before'] ]['always_keep'] ) && ( null === $fits || $fits >= GuardNgin_Backup_Space::COPIES ) ) {
			$s['kept'][ $is['before'] ] = $is['lost'] ? time() + self::DAYS * DAY_IN_SECONDS : self::first() + self::DAYS * DAY_IN_SECONDS;
			$s['say']                   = implode( '; ', array_merge( $is['lost'], $is['own'] ) ) . '. Seen on ' . wp_date( 'Y-m-d' ) . '.';
			self::save( $s ); // First the note whose mark it is.
			GuardNgin_Backup_New::keep( array( $is['before'] ) );
			return;
		}
		$s['say'] = $s['kept'] ? $s['say'] : '';
		$s === $was || self::save( $s );
	}

	/**
	 * Backups with a mark from here. They go in some days, like those that GuardNgin_Backup_New has marked.
	 *
	 * @return int[] Times.
	 */
	public static function kept() {
		return array_keys( self::state()['kept'] );
	}

	/** GuardNgin is switched off: UpdraftPlus decides again how many it keeps. */
	public static function release() {
		$s = self::state();
		if ( $s['kept'] ) {
			GuardNgin_Backup_New::let_go( array_keys( $s['kept'] ) );
			self::save( array( 'kept' => array(), 'say' => '' ) + $s );
		}
	}
}
