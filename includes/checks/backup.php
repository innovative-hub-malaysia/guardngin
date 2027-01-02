<?php
/**
 * Module: backup (UpdraftPlus)
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

// lane backup. In the request that updates GuardNgin, the list of the files to load is still the old one.
require_once dirname( __DIR__ ) . '/class-guardngin-backup-space.php';
require_once dirname( __DIR__ ) . '/class-guardngin-backup-smaller.php';
require_once dirname( __DIR__ ) . '/class-guardngin-backup-old.php';
require_once dirname( __DIR__ ) . '/class-guardngin-backup-names.php'; // lane whole

/**
 * Class GuardNgin_Check_Backup
 */
class GuardNgin_Check_Backup {

	// lane backup.
	/** Days: the newest complete backup is late, and it is a point for our team. UpdraftPlus makes one every two weeks, and it can be some days late. */
	const LATE = 21;

	/** Days: two in a row did not come, and a person here must do something. */
	const LOST = 30;
	// end of lane backup.

	// lane cache: opens(), and a new backup by itself before a person is asked (GuardNgin_Backup_New, also in run()).
	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'whole', 'run', 'opens' );
	}

	/**
	 * lane backup: open what nobody has opened yet, so that run() counts no damaged backup as a good one.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null No items.
	 */
	public static function whole( $job ) {
		if ( ! GuardNgin_Tools::active( 'updraftplus/updraftplus.php' ) ) {
			return array();
		}
		// lane whole: first each file, then the names in all of them.
		if ( empty( $job->data['opened'] ) ) {
			if ( null === GuardNgin_Backup_Look::all( $job ) ) {
				return null;
			}
			$job->data['opened'] = 1;
		}
		$done = GuardNgin_Backup_Names::all( $job );
		if ( null !== $done ) {
			GuardNgin_Backup_Names::night();
		}
		return $done;
	}

	/**
	 * lane backup: the two numbers of days above, for a website with a rarer schedule, where there is no space for the standard.
	 *
	 * @return int[] Late, lost.
	 */
	private static function days() {
		$days = 0;
		foreach ( array( 'updraft_interval', 'updraft_interval_database' ) as $name ) {
			$days = max( $days, (int) ceil( GuardNgin_Backup_Space::every( (string) get_option( $name, 'manual' ) ) / DAY_IN_SECONDS ) );
		}
		return $days > 14 ? array( $days + 7, 2 * $days + 1 ) : array( self::LATE, self::LOST );
	}

	/**
	 * Can the newest backup be opened?
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function opens( $job ) {
		return GuardNgin_Tools::active( 'updraftplus/updraftplus.php' ) ? GuardNgin_Backup_Look::run( $job ) : array();
	}
	// end of lane cache

	/**
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
		$t   = 'GuardNgin_Tools';
		$out = array();
		if ( ! $t::active( 'updraftplus/updraftplus.php' ) ) {
			// lane standard.
			return GuardNgin_Standard_Install::points( 'updraft', 'backup-plugin' );
		}
		// lane back.
		GuardNgin_Return_Work::seen( 'updraft' );
		GuardNgin_Backup_New::look(); // lane cache.
		GuardNgin_Backup_Space::look(); // lane backup.
		$sets = self::sets();
		$all  = $sets;
		$good = array_filter( wp_list_pluck( $sets, 'complete' ) );
		$last = $good ? max( array_keys( $good ) ) : 0;
		$days = $last ? (int) floor( ( time() - $last ) / DAY_IN_SECONDS ) : null;
		$dark = array_filter( wp_list_pluck( $sets, 'dark' ) );
		$sets = $dark ? array() : $sets; // Nobody knows whether the files are there. The runner says so.
		if ( $dark ) {
			$last = 0;
		} elseif ( ! $sets && GuardNgin_Standard::profile( 'updraft' )::soon() ) {
			// lane standard: GuardNgin has just set it up. Two days later it is a point for a person again.
			$out[] = $t::item( 'backup-complete', 'info', 'The first backup has not been made yet', GuardNgin_Standard_Updraft::soon() );
		} elseif ( ! $last ) {
			$lost  = $sets ? current( $sets )['names']['lost'] : array(); // lane whole
			$out[] = GuardNgin_Backup_New::judge( $t::item( 'backup-complete', 'ask', 'No complete backup', 'No set has all parts with their files on the server or in remote storage. Make a new backup before anything else.' . ( $lost ? ' ' . GuardNgin_Backup_Names::words( $lost ) : '' ) ) ); // lane cache: judge().
		} else {
			// lane backup.
			list( $late, $lost ) = self::days();
			$late                = time() - $last >= $late * DAY_IN_SECONDS;
			$lost                = time() - $last >= $lost * DAY_IN_SECONDS;
			$out[] = $t::item( 'backup-complete', $late ? 'ask' : 'ok', 'Last complete backup: ' . wp_date( 'Y-m-d H:i', $last ), $late ? $days . ' days old. Make a new one.' : 'All parts are there: ' . $sets[ $last ]['parts'] . ', ' . $t::mb( $sets[ $last ]['size'] ) . '.' . GuardNgin_Backup_Names::note( $sets[ $last ]['names'] ) ) + ( $late && ! $lost ? array( 'who' => 'team' ) : array() );
			// lane cache.
			$out[0] = $late ? GuardNgin_Backup_New::judge( $out[0] ) : $out[0];
			$new    = max( array_keys( $sets ) );
			if ( $sets[ $new ]['wrong'] && ! GuardNgin_Backup_New::is_running() ) {
				// The newest one cannot be used, although an older one is complete.
				$out[] = GuardNgin_Backup_New::judge( $t::item( 'backup-damaged', 'ask', 'Damaged files in the newest backup: ' . count( $sets[ $new ]['wrong'] ), 'Backup of ' . wp_date( 'Y-m-d H:i', $new ) . '. ' . self::damage( $sets[ $new ] ) . ' The website cannot be brought back with it. The complete one before it is from ' . wp_date( 'Y-m-d', $last ) . '. Delete no older backup until there is a new one that is good.' ) );
				unset( $sets[ $new ] );
			} elseif ( $sets[ $new ]['names']['lost'] && ! GuardNgin_Backup_New::is_running() ) {
				// lane whole. Nobody here can do more than GuardNgin does. After a second one like this a person has to tell us.
				$lost = $sets[ $new ]['names']['lost'];
				$n    = number_format_i18n( array_sum( array_column( $lost, 0 ) ) );
				$item = $t::item( 'backup-damaged', 'ask', 'Files are missing in the newest backup: ' . $n, 'Backup of ' . wp_date( 'Y-m-d H:i', $new ) . '. ' . GuardNgin_Backup_Names::words( $lost ) . ' The website itself is fine. The complete backup before it is from ' . wp_date( 'Y-m-d', $last ) . ', and it stays until there is a new one that is complete.' ) + array( 'who' => 'team' );
				$is   = GuardNgin_Backup_New::judge( $item );
				// A new one did not help, or GuardNgin cannot make one: no space, or UpdraftPlus is not ready.
				$out[] = 'ask' === $is['status'] ? array( 'title' => 'Files are missing in the newest backup, and a person has to look: ' . $n ) + array_diff_key( $is, array( 'who' => '' ) ) : $is;
				unset( $sets[ $new ] );
			}
		}
		$bad = array();
		$not = 0; // lane backup.
		foreach ( $sets as $time => $s ) {
			// lane whole: an older one in which files are missing does not count, and is no point: nobody has to do anything about it.
			if ( ! $s['complete'] && ! GuardNgin_Backup_Space::half( $s ) && implode( ', ', GuardNgin_Backup_Names::why( $s['names']['lost'] ) ) !== $s['why'] ) { // lane backup: half().
				$bad[] = wp_date( 'Y-m-d', $time ) . ' (' . $s['why'] . ')';
				$not  += $s['wrong'] ? 1 : 0;
			}
		}
		if ( $bad ) {
			$out[] = $t::item( 'backup-incomplete', $last ? 'info' : 'ask', 'Incomplete backups in the list: ' . count( $bad ), $t::join( $bad, 4 ) . '. They cannot be used to restore the whole site.' . ( $not ? ' Damaged ones do not count as backups, and GuardNgin deletes nothing because of them.' : '' ) ) + ( $last ? array( 'who' => 'team' ) : array() );
		}
		// lane standard: with a test. The two points below stay for a version of the plugin that works in another way.
		$can = ! GuardNgin_Standard::compare( 'updraft' )['why'];
		$out = array_merge( $out, $can ? GuardNgin_Standard::points( 'updraft' ) : array() );
		// lane backup-standard: what only our team has to know. Id => title, text.
		$facts = $dark ? array() : GuardNgin_Backup_Old::facts();
		foreach ( $out as $n => $i ) {
			if ( ! empty( $i['fact'] ) ) {
				$facts[ $i['id'] ] = array( $i['title'], $i['detail'] );
				unset( $out[ $n ] );
			}
		}
		if ( $can && ( GuardNgin_Backup_Space::is_full() || GuardNgin_Backup_Space::other() ) ) {
			// lane backup: too little space for the standard, and its own point says it. Or another plugin makes the backups. Nobody says here that all is set.
			$out = array_filter( $out, static function ( $i ) {
				return 'standard-updraft' !== $i['id'] || 'ok' !== $i['status'];
			} );
		}
		$less  = $dark ? array( 'items' => array(), 'facts' => array() ) : GuardNgin_Backup_Smaller::look( $all );
		$out   = array_merge( $out, $can ? GuardNgin_Backup_Space::points() : array(), $less['items'] ); // lane backup.
		$facts = $facts + $less['facts'] + ( $can ? GuardNgin_Backup_Space::facts() : array() );
		foreach ( array( 'updraft_interval' => 'files', 'updraft_interval_database' => 'database' ) as $option => $what ) {
			if ( ! $can && 'manual' === get_option( $option, 'manual' ) ) {
				$out[] = $t::item( 'backup-schedule-' . $what, 'ask', 'No automatic backup of the ' . $what, 'Set a schedule in UpdraftPlus > Settings.' );
			}
		}
		$of = array();
		foreach ( array_keys( $good ) as $time ) {
			$of[] = wp_date( 'j F Y', $time );
		}
		// One number for people. How many UpdraftPlus is told to keep is another number, and only for our team.
		$out[] = $t::item( 'backup-number', count( $good ) >= 2 ? 'ok' : 'info', 'Complete backups: ' . count( $good ), $of ? 'Of ' . $t::join( $of, 6 ) . '.' : '' ) + array( 'team' => 'UpdraftPlus is set to keep ' . (int) get_option( 'updraft_retain', 1 ) . ' of the files and ' . (int) get_option( 'updraft_retain_db', 1 ) . ' of the database.' . GuardNgin_Backup_Space::note() . implode( '', array_map( static function ( $fact ) {
			return ' ' . $fact[0] . '. ' . $fact[1];
		}, $facts ) ) ) + ( $facts ? array( 'facts' => array_combine( array_keys( $facts ), array_column( $facts, 0 ) ) ) : array() );

		$size = 0;
		foreach ( GuardNgin_Sight::glob( $t::updraft_dir() . '/*' ) as $f ) {
			$size += GuardNgin_Sight::is_file( $f ) ? GuardNgin_Sight::ask( 'filesize', $f ) : 0;
		}
		$out[] = $t::item( 'backup-space', 'info', 'Space used by backups: ' . $t::mb( $size ), 'Folder ' . $t::short( $t::updraft_dir() ) . '.' );

		$empty = $t::empty_leftovers();
		if ( $empty ) {
			$out[] = $t::item( 'backup-empty-files', 'fix', 'Empty files left by failed backups: ' . count( $empty ), $t::join( array_map( 'basename', $empty ), 3 ), 'empty-temp-files' );
		}
		return array_merge( $out, GuardNgin_Return_Work::places() ); // lane back.
	}

	/**
	 * lane backup: what is wrong with the files of a damaged backup.
	 *
	 * @param array $s See sets().
	 * @return string
	 */
	private static function damage( $s ) {
		$size = array_diff( $s['wrong'], array_keys( $s['cut'] ) );
		$cut  = array();
		foreach ( $s['cut'] as $name => $why ) {
			$cut[] = $name . ' (' . $why . ')';
		}
		return trim( ( $size ? 'These files do not have the size that UpdraftPlus wrote down for them: ' . GuardNgin_Tools::join( $size, 5 ) . '.' : '' ) . ( $cut ? ' These files cannot be opened: ' . GuardNgin_Tools::join( $cut, 5 ) . '.' : '' ) );
	}

	/**
	 * Time of the newest complete backup, 0 when there is none.
	 *
	 * @return int
	 */
	public static function last_complete() {
		$good = array_filter( wp_list_pluck( self::sets(), 'complete' ) );
		return $good ? max( array_keys( $good ) ) : 0;
	}

	/**
	 * lane whole: the same for an update. One whose names are not compared yet counts only when the comparison did not end in a night: a known
	 * hole cannot wait for it.
	 *
	 * @return int
	 */
	public static function last_sure() {
		foreach ( self::sets() as $time => $set ) {
			if ( $set['complete'] && ! GuardNgin_Backup_Names::is_early( $time, $set['names'] ) ) {
				return $time;
			}
		}
		return 0;
	}

	/**
	 * Every backup set in the list, compared with the files on the disk. The list alone proves nothing.
	 *
	 * @return array Time => complete, why, parts, size, dark (nobody can see its files), wrong (names of files with another size than noted, or damaged), cut (name => what is wrong, when it was opened), names (see GuardNgin_Backup_Names::of()).
	 */
	public static function sets() {
		$need = array( 'db' );
		foreach ( array( 'plugins', 'themes', 'uploads' ) as $part ) {
			if ( get_option( 'updraft_include_' . $part, 1 ) ) {
				$need[] = $part;
			}
		}
		$out = array();
		foreach ( (array) get_option( 'updraft_backup_history', array() ) as $time => $b ) {
			if ( is_numeric( $time ) && is_array( $b ) ) {
				// The other files of wp-content are only in a backup where they are needed. When they are in it, they must be good.
				$one = self::one( $b, empty( $b['others'] ) ? $need : array_merge( $need, array( 'others' ) ), GuardNgin_Tools::updraft_dir() );
				// lane whole: all its files are there, and still files of the website can be missing in them.
				$one['names'] = GuardNgin_Backup_Names::of( (int) $time, $b );
				if ( $one['names']['lost'] ) {
					$one['complete'] = false;
					$one['why']      = implode( ', ', array_filter( array_merge( array( $one['why'] ), GuardNgin_Backup_Names::why( $one['names']['lost'] ) ) ) );
				}
				$out[ (int) $time ] = $one;
			}
		}
		krsort( $out );
		return $out;
	}

	/**
	 * Is one set complete?
	 *
	 * @param array  $b    Entry of UpdraftPlus.
	 * @param array  $need Parts it must have.
	 * @param string $dir  Backup folder.
	 * @return array
	 */
	public static function one( $b, $need, $dir ) {
		$remote  = array_filter( (array) ( isset( $b['service'] ) ? $b['service'] : array() ), static function ( $s ) {
			return $s && 'none' !== $s && 'email' !== $s;
		} );
		$missing = array();
		$wrong   = array(); // GuardNgin_Backup_Space counts them.
		$cut     = array(); // lane backup.
		$size    = 0;
		$dark    = false;
		foreach ( $need as $part ) {
			if ( empty( $b[ $part ] ) ) {
				$missing[] = $part . ' missing';
				continue;
			}
			foreach ( array_values( (array) $b[ $part ] ) as $n => $name ) {
				$file   = $dir . '/' . basename( (string) $name );
				$key    = $part . ( $n ? $n : '' ) . '-size';
				$should = isset( $b[ $key ] ) ? (int) $b[ $key ] : 0;
				$is     = GuardNgin_Sight::is_file( $file ) ? GuardNgin_Sight::ask( 'filesize', $file ) : -1;
				if ( null === $is ) {
					$dark = true; // It is there. How large it is, nobody knows.
					continue;
				}
				$is     = (int) $is;
				$dark   = $dark || ( $is < 0 && ! $remote && ! GuardNgin_Sight::gone( $file ) );
				$size  += max( $is, $should );
				if ( $is < 0 && ! $remote ) {
					$missing[] = $part . ' file not on the server';
				} elseif ( $is >= 0 && ( 0 === $is || ( $should && $is !== $should ) ) ) {
					$missing[] = $part . ' file has the wrong size';
					$wrong[]   = basename( (string) $name );
				} elseif ( $is > 0 && GuardNgin_Backup_Look::known( $file, $is ) ) {
					// lane backup.
					$cut[ basename( $file ) ] = GuardNgin_Backup_Look::known( $file, $is );
					$missing[]                = $part . ' file is damaged';
					$wrong[]                  = basename( $file );
				}
			}
		}
		return array(
			'complete' => ! $missing,
			'why'      => implode( ', ', array_unique( $missing ) ),
			'parts'    => count( $need ),
			'size'     => $size,
			'dark'     => $dark,
			'wrong'    => $wrong,
			'cut'      => $cut,
		);
	}
}
