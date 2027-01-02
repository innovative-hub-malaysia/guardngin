<?php
/**
 * The backup that has to be there before something goes by itself.
 *
 * - No complete backup that is fresh: UpdraftPlus makes a new one (GuardNgin_Backup_New), and the next night goes on.
 * - ManageWP goes only when UpdraftPlus makes a backup every two weeks by itself. Where its schedule is rarer, or where it has none,
 *   GuardNgin sets it, and the last 4 are kept, or 3 or 2 where the hosting account has less space (GuardNgin_Backup_Space).
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-text.php';

require_once __DIR__ . '/class-guardngin-backup-space.php';
require_once __DIR__ . '/class-guardngin-backup-new.php';
require_once __DIR__ . '/class-guardngin-standard-profile.php';
require_once __DIR__ . '/class-guardngin-standard-updraft.php';

/**
 * Class GuardNgin_Goes_Backup
 */
class GuardNgin_Goes_Backup {

	/** The fix that sets UpdraftPlus to every two weeks. Its name is from the time of one every week, and it stands in History. */
	const WEEKLY = 'weekly-backup';

	/** Id of its state in the option of GuardNgin_Standard. */
	const ID = 'updraft';

	// ---------------------------------------------------------------- ManageWP.

	/**
	 * Why can ManageWP not go now? The same for a click and for the night: this website needs a backup of its own first.
	 *
	 * @return string Empty = it can. Else a sentence.
	 */
	public static function worker() {
		GuardNgin_Runner::load( 'backup' );
		if ( ! GuardNgin_Tools::active( GuardNgin_Standard_Updraft::PLUGIN ) ) {
			return GuardNgin_Goes::NO . 'UpdraftPlus is not switched on, so this website has no backup of its own.';
		}
		if ( ! self::is_regular() ) {
			$why = self::why_not();
			return GuardNgin_Goes::NO . 'UpdraftPlus does not make a backup every two weeks yet. ' . ( '' === $why ? 'GuardNgin sets that by itself.' : $why );
		}
		$why = self::worker_needs();
		$dir = WP_PLUGIN_DIR . '/' . dirname( GuardNgin_Clean_Proof::WORKER );
		$all = '' === $why ? GuardNgin_Clean_Files::paths( $dir ) : array();
		$why = is_array( $all ) && $all ? GuardNgin_Goes_Use::opened( $dir, $all ) : $why;
		return '' === $why ? '' : GuardNgin_Goes::NO . $why . '.';
	}

	/**
	 * Does ManageWP wait for a newer backup?
	 *
	 * @return string Empty = no. Else why, to stand behind "because".
	 */
	private static function worker_needs() {
		$all = array();
		foreach ( array( WP_PLUGIN_DIR . '/' . dirname( GuardNgin_Clean_Proof::WORKER ), WPMU_PLUGIN_DIR . '/' . GuardNgin_Clean_Proof::LOADER ) as $path ) {
			if ( file_exists( $path ) ) {
				$all[] = $path;
			}
		}
		return GuardNgin_Goes::backup( $all );
	}

	/**
	 * ManageWP goes by itself on every website. Not when a person decided to keep it or ignores the point, and not in a network. The only
	 * place that decides it.
	 *
	 * @return bool
	 */
	public static function worker_kept() {
		return is_multisite() || get_option( GuardNgin_Clean::KEEP ) || in_array( 'house-managewp', GuardNgin_Runner::ignored(), true );
	}

	/**
	 * After a good new backup that GuardNgin asked for: no other one for a deletion before this time. A server can touch the files every
	 * night, and then no backup is ever newer than they are. Each new one also keeps the older ones, so the account would become full.
	 * Longer than two weeks: the one of the schedule comes in between, and with it UpdraftPlus takes the old ones away again.
	 */
	const REST = 15 * DAY_IN_SECONDS;

	/**
	 * Is ManageWP here, and does it go by itself? Only then it needs a backup by the schedule.
	 *
	 * @return bool
	 */
	private static function worker_goes() {
		$off = GuardNgin_Fixes::off( GuardNgin_Clean_List::FIX . GuardNgin_Clean_List::WORKER );
		return GuardNgin_Clean::has_worker() && ! self::worker_kept() && ! ( $off && 'undone' === $off['why'] );
	}

	// ---------------------------------------------------------------- A backup every two weeks.

	/**
	 * Does UpdraftPlus save files and database at least every two weeks by itself? A schedule without its timer is none.
	 *
	 * @return bool
	 */
	public static function is_regular() {
		foreach ( GuardNgin_Standard_Updraft::TIMERS as $name => $timer ) {
			if ( ! GuardNgin_Backup_Space::often( (string) GuardNgin_Lock::fresh( $name, 'manual' ) ) || ! wp_next_scheduled( $timer ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Why does GuardNgin not set it by itself?
	 *
	 * @return string Empty = it does. Else one or two sentences.
	 */
	public static function why_not() {
		$why = GuardNgin_Standard_Updraft::ready();
		if ( '' !== $why ) {
			return $why;
		}
		$off = GuardNgin_Fixes::off( self::WEEKLY );
		if ( $off ) {
			return 'undone' === $off['why'] ? 'Somebody took that back on ' . wp_date( 'j F Y', $off['time'] ) . '.' : 'GuardNgin tried to set it on ' . wp_date( 'j F Y', $off['time'] ) . ': ' . $off['message'];
		}
		return self::no_room();
	}

	/**
	 * Is there a reason to leave the schedule alone, whoever asks? More backups can fill the account.
	 *
	 * @return string Empty = no.
	 */
	private static function no_room() {
		$plan = GuardNgin_Backup_Space::plan();
		if ( $plan['leave'] ) {
			return $plan['leave'];
		}
		if ( $plan['full'] ) {
			return 'There is too little space in the hosting account for a backup every two weeks, or nobody knows how much there is.';
		}
		return GuardNgin_Backup_Space::far() ? 'The backups go to another place too, and GuardNgin cannot see how much space is left there.' : '';
	}

	/**
	 * The fix.
	 *
	 * @param bool $auto By itself.
	 * @return array ok, message, old, new.
	 */
	public static function set( $auto ) {
		GuardNgin_Runner::load( 'backup' );
		$class = 'GuardNgin_Standard_Updraft';
		$why   = $class::ready();
		$why   = '' === $why && ( $auto || GuardNgin_Backup_Space::is_full() ) ? self::no_room() : $why;
		if ( '' !== $why ) {
			return array( 'ok' => false, 'message' => 'Nothing was changed. ' . $why, 'later' => true );
		}
		// First how many are kept, then how often: a break in between changes nothing that matters.
		$to   = array();
		$plan = GuardNgin_Backup_Space::plan();
		foreach ( array_keys( GuardNgin_Backup_Space::HALVES ) as $name ) {
			if ( (int) GuardNgin_Lock::fresh( $name, 0 ) < (int) $plan['number'][ $name ] ) {
				$to[ $name ] = (string) $plan['number'][ $name ]; // Never fewer than somebody has chosen.
			}
		}
		foreach ( GuardNgin_Backup_Space::HALVES as $name ) {
			$to[ $name ] = GuardNgin_Backup_Space::want( $name );
		}
		$old = array_map( 'strval', $class::read( array_keys( $to ) ) );
		$new = array_diff_assoc( $to, $old );
		if ( ! $new ) {
			return array( 'ok' => true, 'message' => 'UpdraftPlus makes a backup every two weeks already. Nothing was changed.', 'old' => array(), 'new' => array() );
		}
		$old = array_intersect_key( $old, $new );
		if ( ! GuardNgin_Fixes::note( $old, $new ) ) {
			return array( 'ok' => false, 'message' => 'Nothing was changed. The database did not keep a note of GuardNgin.', 'later' => true );
		}
		return self::finish( $old, $new );
	}

	/**
	 * Write the new values and look whether UpdraftPlus and WordPress kept them. Also in a later request, when PHP was killed in between.
	 *
	 * @param array $old  Name => value of before.
	 * @param array $new  Name => value.
	 * @param bool  $back Do not try it any more, the old values come back.
	 * @return array ok, message, old, new.
	 */
	public static function finish( $old, $new, $back = false ) {
		GuardNgin_Runner::load( 'backup' );
		$class = 'GuardNgin_Standard_Updraft';
		$why   = $class::ready();
		if ( '' !== $why ) {
			return array( 'ok' => false, 'message' => $why . ' Look at the schedule in UpdraftPlus > Settings: it can be the new one in part.', 'later' => true );
		}
		// What is neither the old nor the new value is from a person, who was there in between.
		foreach ( $class::read( array_keys( $new ) ) as $name => $is ) {
			if ( ! in_array( (string) $is, array( (string) $old[ $name ], (string) $new[ $name ] ), true ) ) {
				unset( $old[ $name ], $new[ $name ] );
			}
		}
		$why = 'It was stopped several times.';
		if ( ! $back && $new ) {
			$why = self::put( $new );
			if ( '' === $why ) {
				self::remember( $new, false );
				$n = (int) GuardNgin_Lock::fresh( 'updraft_retain', 0 );
				return array( 'ok' => true, 'message' => 'UpdraftPlus makes a backup of the files and the database every two weeks now, and keeps the last ' . $n . '. The next one comes on ' . wp_date( 'j F Y', (int) wp_next_scheduled( 'updraft_backup' ) ) . '.', 'old' => $old, 'new' => $new );
			}
		}
		if ( ! $new ) {
			return array( 'ok' => true, 'message' => 'Somebody has changed the schedule of UpdraftPlus at the same time, and it stays like that.', 'old' => array(), 'new' => array() );
		}
		$left = self::put( $old );
		return array( 'ok' => false, 'message' => $why . ( '' === $left ? ' The old settings are back.' : ' The old settings did not come back. Look at UpdraftPlus > Settings.' ), 'later' => true );
	}

	/**
	 * Undo.
	 *
	 * @param array $line Line in History.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		GuardNgin_Runner::load( 'backup' );
		$class = 'GuardNgin_Standard_Updraft';
		$why   = $class::ready();
		if ( '' !== $why ) {
			return array( 'ok' => false, 'message' => $why . ' Nothing was put back.' );
		}
		$old = (array) $line['old'];
		foreach ( $class::read( array_keys( $old ) ) as $name => $is ) {
			if ( (string) $is !== (string) $line['new'][ $name ] ) {
				unset( $old[ $name ] );
			}
		}
		if ( ! $old ) {
			return array( 'ok' => false, 'message' => 'Somebody changed these settings again after this. Nothing was put back.' );
		}
		$why = self::put( $old );
		if ( '' !== $why ) {
			return array( 'ok' => false, 'message' => $why . ' Look at UpdraftPlus > Settings.' );
		}
		self::remember( $old, true );
		return array( 'ok' => true, 'message' => 'UpdraftPlus has its old settings again. GuardNgin keeps UpdraftPlus as in the standard, so the next check sets them once more.' );
	}

	/**
	 * Write some settings, and read them again.
	 *
	 * @param array $values Name => value.
	 * @return string Empty = all of them are there.
	 */
	private static function put( $values ) {
		$class = 'GuardNgin_Standard_Updraft';
		try {
			$class::write( $values );
		} catch ( Throwable $e ) {
			return 'UpdraftPlus stopped with an error: ' . rtrim( GuardNgin_Text::short( $e->getMessage() ), '. ' ) . '.';
		}
		foreach ( $class::read( array_keys( $values ) ) as $name => $is ) {
			if ( (string) $is !== (string) $values[ $name ] ) {
				return 'UpdraftPlus did not keep the setting ' . $name . '.';
			}
		}
		$is = $class::test( array_keys( $values ), $values );
		return true === $is ? '' : (string) $is;
	}

	/**
	 * Note it in the way of 1.6.0. Else that version would read it as a change of somebody else. "agreed" stays as it is: nobody has said yes to
	 * the other standard settings.
	 *
	 * @param array $values Name => value.
	 * @param bool  $person A person has put these back, so they are the ones that this person wants.
	 */
	private static function remember( $values, $person ) {
		if ( ! ( class_exists( 'GuardNgin_Standard', false ) && is_callable( array( 'GuardNgin_Standard', 'save' ) ) ) ) {
			return; // The real frame looks itself.
		}
		$is = GuardNgin_Standard::state( self::ID );
		GuardNgin_Standard::save(
			self::ID,
			array(
				'seen' => $values + $is['seen'],
				'look' => time(),
				'own'  => $person ? array_diff_key( $is['own'], $values ) : $values + $is['own'],
				'kept' => $person ? $values + $is['kept'] : array_diff_key( $is['kept'], $values ),
			)
		);
	}

	// ---------------------------------------------------------------- The points.

	/**
	 * Is the new backup that GuardNgin asked for there? Asked in every round, so that the marks on the older ones go again.
	 */
	public static function settle() {
		// From 1.6.0 on the check of the backup does this itself, after it has opened the files.
		if ( GuardNgin_Runner::readonly() || ( class_exists( 'GuardNgin_Backup_Look', false ) && method_exists( 'GuardNgin_Backup_Look', 'run' ) ) || ! GuardNgin_Tools::active( GuardNgin_Standard_Updraft::PLUGIN ) ) {
			return;
		}
		$class = GuardNgin_Runner::load( 'backup' );
		GuardNgin_Backup_New::look();
		$last = $class::last_complete();
		$is   = $last ? GuardNgin_Goes_Set::wrong( $last ) : '';
		if ( $last && ( '' === $is || ! GuardNgin_Goes_Set::dark( $last ) ) ) {
			// Nobody knows it yet when it lies somewhere else, and UpdraftPlus has not come to its end.
			GuardNgin_Backup_New::opened( $last, '' === $is );
		}
	}

	/**
	 * What the backup needs before something goes.
	 *
	 * @param string $need Why a plugin or theme waits for a backup, empty = none of them does.
	 * @return array Items.
	 */
	public static function items( $need ) {
		$class = GuardNgin_Runner::load( 'backup' );
		if ( array_filter( wp_list_pluck( $class::sets(), 'dark' ) ) ) {
			return array(); // Nobody can see the backups now. The check of the backup says so.
		}
		$out  = array();
		$goes = self::worker_goes();
		if ( $goes && GuardNgin_Tools::active( GuardNgin_Standard_Updraft::PLUGIN ) ) {
			if ( ! self::is_regular() ) {
				$out[] = self::weekly();
			}
			if ( '' === $need && ( ! $out || 'fix' === $out[0]['status'] ) ) {
				$need = self::worker_needs(); // Asked for in the same round: the first one of the new schedule comes only at night.
			}
		}
		if ( '' !== $need ) {
			$out[] = self::newer( $need );
		}
		return $out;
	}

	/**
	 * The point about the schedule.
	 *
	 * @return array Item.
	 */
	private static function weekly() {
		$space = 'GuardNgin_Backup_Space';
		$now   = array();
		foreach ( array( 'updraft_interval' => 'files', 'updraft_interval_database' => 'database' ) as $name => $half ) {
			$every = (string) GuardNgin_Lock::fresh( $name, 'manual' );
			$timer = wp_next_scheduled( GuardNgin_Standard_Updraft::TIMERS[ $name ] );
			$now[] = $half . ': ' . $space::name( 'manual' === $every || $timer ? $every : '' );
		}
		$now = ' Now it is: ' . implode( ', ', $now ) . '.';
		$why = self::why_not();
		if ( '' === $why ) {
			$n = $space::plan()['number']['updraft_retain'];
			return GuardNgin_Tools::item( 'updates-goes-weekly', 'fix', 'GuardNgin sets the backup to every two weeks', 'Before ManageWP goes, this website needs a backup of its own every two weeks. UpdraftPlus saves files and database together then, at night, and keeps the last ' . $n . '.' . $now . ' Undo puts the old settings back.', self::WEEKLY ) + array( 'who' => 'team' );
		}
		return GuardNgin_Tools::item( 'updates-goes-weekly', 'ask', 'ManageWP stays until there is a backup every two weeks', $why . $now . ' GuardNgin sets it as soon as there is enough space. Then ManageWP goes by itself after the next complete backup.' ) + array( 'who' => 'team' );
	}

	/**
	 * The point about a new backup.
	 *
	 * @param string $need Why, to stand behind "because".
	 * @return array Item.
	 */
	private static function newer( $need ) {
		$item = GuardNgin_Tools::item( 'updates-goes-backup', 'ask', 'GuardNgin needs a new backup before it deletes or updates something', 'It waits, because ' . $need . '. Without a complete backup it deletes nothing and closes no known security hole.' ) + array( 'who' => 'team' );
		if ( GuardNgin_Runner::readonly() || ! GuardNgin_Tools::active( GuardNgin_Standard_Updraft::PLUGIN ) ) {
			return array( 'status' => 'info' ) + $item; // The check of the backup says what is to do.
		}
		// lane whole.
		$class = GuardNgin_Runner::load( 'backup' ); // comes() is asked from other places too.
		$last  = current( $class::sets() );
		if ( $last && $last['complete'] && $last['names']['open'] ) {
			return array( 'status' => 'info', 'detail' => 'It waits, because ' . GuardNgin_Goes::COMPARES . '. The next check goes on with that.' ) + $item;
		}
		return self::rest( GuardNgin_Backup_New::judge( $item, '' === GuardNgin_Clean_Proof::alarm() ), $item );
	}

	/**
	 * join holes: does a new backup come without a person? The same question as in newer(), for what waits for it.
	 *
	 * @return bool
	 */
	public static function comes() {
		$class = GuardNgin_Runner::load( 'backup' );
		if ( ! GuardNgin_Tools::active( GuardNgin_Standard_Updraft::PLUGIN ) || array_filter( wp_list_pluck( $class::sets(), 'dark' ) ) ) {
			return false;
		}
		return GuardNgin_Runner::readonly() || 'ask' !== self::newer( '' )['status'];
	}

	/**
	 * Would a new backup start, although one that GuardNgin asked for was good only some days ago? Then it waits, see REST.
	 *
	 * @param array $is   What GuardNgin_Backup_New says to the point.
	 * @param array $item The point.
	 * @return array Item.
	 */
	public static function rest( $is, $item ) {
		if ( 'fix' !== $is['status'] || ! GuardNgin_Goes::newest() ) {
			return $is; // With no fresh one at all, nothing was changed after it.
		}
		foreach ( array_reverse( GuardNgin_Fixes::log() ) as $line ) {
			if ( GuardNgin_Backup_New::FIX === $line['fix'] && $line['ok'] ) {
				$from = $line['time'] + self::REST;
				return $from <= time() ? $is : array( 'status' => 'info', 'detail' => 'GuardNgin let UpdraftPlus make a backup on ' . wp_date( 'j F Y', $line['time'] ) . ', and the files were changed after it. It waits for the next one of UpdraftPlus, or lets it make one from ' . wp_date( 'j F Y', $from ) . ' on. ' . $item['detail'] ) + $item;
			}
		}
		return $is;
	}
}
