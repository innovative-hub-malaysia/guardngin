<?php
/**
 * The points about what removed plugins left behind, for "Housekeeping". One for each plugin.
 *
 * - settings and timed jobs: GuardNgin deletes them by itself at night, when the plugin has been gone for 30 days.
 * - tables and folders: a person clicks once.
 * - somebody still names it, or nobody can say it: only shown.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-clock.php';

/**
 * Class GuardNgin_Clean_Look
 */
class GuardNgin_Clean_Look {

	/** Start of the names of the points. */
	const ID = 'house-gone-';

	/**
	 * Step of the check: what did plugins of the list leave?
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function gone( $job ) {
		if ( ! isset( $job->data['clean'] ) ) {
			GuardNgin_Site::readonly() || GuardNgin_Clean::expire();
			$there = array();
			$dark  = false;
			foreach ( array_keys( GuardNgin_Clean_List::all() ) as $slug ) {
				$gone = GuardNgin_Clean_Proof::gone( $slug );
				$has  = $gone ? GuardNgin_Clean_Proof::found( $slug ) : array();
				$dark = $dark || null === $gone || null === $has;
				if ( $has && array_filter( $has ) ) {
					$there[ $slug ] = self::able( $slug, $has );
				}
			}
			if ( $dark ) {
				// The step says by itself that the plugins or the database could not be read.
				return array();
			}
			GuardNgin_Clean::saw( array_keys( $there ) );
			$job->data['clean'] = array( 'there' => $there, 's' => $there ? GuardNgin_Clean_Proof::begin( $there ) : null );
		}
		$d = $job->data['clean'];
		if ( ! $d['there'] ) {
			return self::copies();
		}
		if ( ! GuardNgin_Clean_Proof::search( $job->data['clean']['s'] ) ) {
			return null;
		}
		$s   = $job->data['clean']['s'];
		$out = self::copies();
		foreach ( $d['there'] as $slug => $has ) {
			$out[] = self::item( $slug, $has, isset( $s['used'][ $slug ] ) ? array_keys( $s['used'][ $slug ] ) : array(), $s['unread'] );
		}
		return $out;
	}

	/**
	 * Copies that somebody should know of.
	 *
	 * @return array No item, or one.
	 */
	private static function copies() {
		$all = GuardNgin_Clean::open_copies();
		return $all ? array( GuardNgin_Tools::item( 'house-copies-kept', 'info', 'Copies that GuardNgin keeps for 30 days: ' . count( $all ), implode( ' ', $all ) ) + array( 'who' => 'team' ) ) : array();
	}

	/**
	 * Take out what GuardNgin cannot copy or give back, with the reason.
	 *
	 * @param string $slug Name in the list.
	 * @param array  $has  See GuardNgin_Clean_Proof::found().
	 * @return array The same, and stay: what it is => why it stays, and late, dark and where, see GuardNgin_Clean::late().
	 */
	private static function able( $slug, $has ) {
		$has['stay'] = array();
		$has        += GuardNgin_Clean::late( $slug, $has );
		foreach ( GuardNgin_Clean::shapes( $slug, $has['tables'] ) as $table => $shape ) {
			if ( is_string( $shape ) ) {
				$has['stay'][ 'table ' . $table ] = $shape;
				$has['tables']                    = array_diff( $has['tables'], array( $table ) );
			}
		}
		foreach ( $has['folders'] as $n => $path ) {
			$all = GuardNgin_Clean::folder_stays( $slug, $path );
			if ( '' !== $all ) {
				$has['stay'][ 'folder wp-content/' . $path ] = $all;
				unset( $has['folders'][ $n ] );
			}
		}
		// lane 156: folders in which a file manager can have files of people.
		foreach ( GuardNgin_Goes_Use::people( GuardNgin_Clean_List::one( $slug ) ) as $one ) {
			list( $what, $why )   = explode( ' (', rtrim( $one, ')' ), 2 );
			$has['stay'][ $what ] = $why;
		}
		$has['tables']  = array_values( $has['tables'] );
		$has['folders'] = array_values( $has['folders'] );
		return $has;
	}

	/**
	 * Step of the check: is ManageWP installed?
	 *
	 * @return array
	 */
	public static function managewp() {
		$t = 'GuardNgin_Tools';
		if ( ! GuardNgin_Clean::has_worker() ) {
			return array();
		}
		$id   = 'house-managewp';
		$fix  = GuardNgin_Clean_List::FIX . GuardNgin_Clean_List::WORKER;
		$on   = $t::active( GuardNgin_Clean_Proof::WORKER ) ? 'is on' : 'is installed, but off';
		$what = 'The plugin ManageWP Worker ' . $on . '. ';
		if ( GuardNgin_Clean::runs( GuardNgin_Clean_List::WORKER ) ) {
			return array( $t::item( $id, 'info', 'GuardNgin is removing ManageWP', 'It goes on by itself, and the end is in History.' ) );
		}
		$off = GuardNgin_Fix_Log::off( $fix );
		if ( $off && 'undone' === $off['why'] ) {
			return array( $t::item( $id, 'info', 'ManageWP is installed, and somebody brought it back', $what . 'That was on ' . wp_date( 'Y-m-d', $off['time'] ) . '. When nobody uses it, delete the plugin under Plugins.' ) );
		}
		if ( get_option( GuardNgin_Clean::KEEP ) ) {
			return array( $t::item( $id, 'info', 'ManageWP is installed, and somebody decided to keep it', $what . 'The decision is in History, with Undo.' ) );
		}
		// lane 156: it goes by itself, as soon as this website has a backup of its own every two weeks, and one that is fresh.
		if ( ! GuardNgin_Goes_Backup::worker_kept() ) {
			$say   = $what . 'Who has the account there can log in here, update and delete. GuardNgin removes it by itself: the plugin, its loader file, its timed jobs and its settings. A copy stays for 30 days, but its keys are deleted and never kept.';
			$keep  = array( 'who' => 'team', 'fixes' => array( 'managewp-keep' ) );
			$alarm = GuardNgin_Clean_Proof::alarm();
			$why   = '' === $alarm ? GuardNgin_Goes::bare( GuardNgin_Goes_Backup::worker() ) : '';
			if ( '' !== $alarm . $why ) {
				return array( $t::item( $id, 'ask', 'ManageWP goes by itself, but not yet', $say . ( '' === $alarm ? ' It waits, because ' . $why . '.' : ' It waits: ' . $alarm ) ) + $keep );
			}
			if ( GuardNgin_Runner::$timed ) {
				return array( $t::item( $id, 'fix', 'ManageWP can still manage this website', $say, $fix ) + $keep );
			}
			return array( $t::item( $id, 'ask', 'ManageWP goes by itself with the next check', $say, $fix ) + $keep + array( 'confirm' => 'GuardNgin removes ManageWP from this website. Its keys are deleted for ever. Go on?' ) );
		}
		// In a network, or ignored: only a person does it.
		return array( $t::item( $id, 'ask', 'ManageWP can still manage this website', $what . 'Who has the account there can log in here, update and delete. Remove it when nobody uses it: GuardNgin takes the plugin, its loader file, its timed jobs and its settings away and keeps a copy for 30 days. Its keys and addresses are deleted and never kept, so after Undo the website has to be connected there again. Keep it when you use ManageWP yourself.', $fix ) + array( 'fixes' => array( 'managewp-keep' ), 'confirm' => 'GuardNgin removes ManageWP from this website. Its keys are deleted for ever. Go on?' ) );
	}

	/**
	 * Is it the round of the night? What removed plugins left goes by itself only then.
	 *
	 * @return bool
	 */
	private static function is_night() {
		return GuardNgin_Runner::$timed && GuardNgin_Clock::is_night();
	}

	/**
	 * One plugin in words.
	 *
	 * @param string $slug   Name in the list.
	 * @param array  $has    See GuardNgin_Clean_Proof::found().
	 * @param array  $used   Who still names it.
	 * @param string $unread What could not be read.
	 * @return array Item.
	 */
	public static function item( $slug, $has, $used = array(), $unread = '' ) {
		$t     = 'GuardNgin_Tools';
		$p     = GuardNgin_Clean_List::one( $slug );
		$id    = self::ID . $slug;
		$fix   = GuardNgin_Clean_List::FIX . $slug;
		$n     = array( 'tables' => count( $has['tables'] ), 'folders' => count( $has['folders'] ), 'options' => count( $has['options'] ), 'jobs' => count( $has['jobs'] ) );
		$title = $p['name'] . ' is gone, but it left something behind: ' . self::count( $n );
		$list  = array();
		if ( $has['tables'] ) {
			$list[] = 'Tables: ' . $t::join( $has['tables'], 6 ) . '.';
		}
		if ( $has['folders'] ) {
			$list[] = 'Folders: wp-content/' . $t::join( $has['folders'], 6 ) . '.';
		}
		if ( $has['options'] ) {
			$list[] = 'Settings: ' . $t::join( array_keys( $has['options'] ), 4 ) . ' (' . max( 1, (int) round( array_sum( $has['options'] ) / 1024 ) ) . ' KB).';
		}
		if ( $has['jobs'] ) {
			$list[] = 'Timed jobs: ' . $t::join( $has['jobs'], 4 ) . '.';
		}
		$stay = array();
		foreach ( isset( $has['stay'] ) ? $has['stay'] : array() as $what => $why ) {
			$stay[] = $what . ' (' . $why . ')';
		}
		if ( $stay ) {
			$list[] = 'GuardNgin does not touch: ' . $t::join( $stay, 6 ) . '.';
		}
		$list = ' ' . implode( ' ', $list );
		if ( ! array_filter( $n ) ) {
			return $t::item( $id, 'info', $p['name'] . ' is gone, but it left something that GuardNgin does not touch', trim( $list ) ) + array( 'who' => 'team' );
		}
		if ( GuardNgin_Clean::runs( $slug ) ) {
			return $t::item( $id, 'info', 'GuardNgin is cleaning up after ' . $p['name'], 'It goes on by itself, and the end is in History.' );
		}
		if ( $used ) {
			return $t::item( $id, 'info', $p['name'] . ' is gone, but somebody still uses what it left: ' . self::count( $n ), 'It stays, because these name it: ' . $t::join( $used, 4 ) . '.' . $list );
		}
		if ( '' !== $unread ) {
			return $t::item( $id, 'info', 'Nobody can say whether something still uses what ' . $p['name'] . ' left: ' . self::count( $n ), 'It stays, because GuardNgin could not read ' . $unread . '.' . $list ) + array( 'who' => 'team' );
		}
		if ( GuardNgin_Clean_Proof::kept( $slug ) ) {
			return $t::item( $id, 'info', $title, 'Somebody ignores this point, so everything stays.' . $list );
		}
		$alarm = GuardNgin_Clean_Proof::alarm();
		if ( $alarm ) {
			$sign = GuardNgin_Clean_Proof::sign(); // lane 155: the page has a link to it.
			return $t::item( $id, 'info', $title, $alarm . $list ) + ( $sign ? array( 'stop' => $sign['id'] ) : array() );
		}
		$off = GuardNgin_Fix_Log::off( $fix );
		if ( $off && 'undone' === $off['why'] ) {
			return $t::item( $id, 'info', $title, 'Somebody put this back on ' . wp_date( 'Y-m-d', $off['time'] ) . ', so GuardNgin does not delete it by itself.' . $list, $fix ) + array( 'confirm' => 'Delete what ' . $p['name'] . ' left behind? No plugin and no design here uses it. A copy stays for 30 days.' ); // join 1517: a person still has the button.
		}
		$since = GuardNgin_Clean::since( $slug );
		$from  = ( $since ? $since : time() ) + GuardNgin_Clean::WAIT * DAY_IN_SECONDS;
		// lane log: some folders go by themselves too.
		$own   = GuardNgin_Clean_Proof::kept( $slug, 'folders' ) ? array() : array_values( array_intersect( $has['folders'], array_keys( GuardNgin_Clean_List::SAFE ) ) );
		$small = $has['options'] || $has['jobs'];
		$light = $small || $own;
		$heavy = ( $has['tables'] && ! GuardNgin_Clean_Proof::kept( $slug, 'tables' ) ) || ( array_diff( $has['folders'], $own ) && ! GuardNgin_Clean_Proof::kept( $slug, 'folders' ) );
		$blind = array_key_exists( 'late', $has ) && null === $has['late'];
		$late  = empty( $has['late'] ) ? array() : $has['late'];
		$dark  = empty( $has['dark'] ) ? '' : ' For some or all of it, the time of the last change is not known.';
		$why   = '';
		foreach ( $own as $path ) {
			$why .= ' That is safe for wp-content/' . $path . ': ' . GuardNgin_Clean_List::SAFE[ $path ] . '.';
		}
		// Somebody else may use the tables. Then the settings beside them do not go by themselves either.
		if ( $light && ! $late && ! $blind && $from <= time() && self::is_night() && ! $off ) {
			return $t::item( $id, 'fix', $title, 'No plugin, theme or loader file names it. GuardNgin deletes ' . implode( ' and ', array_filter( array( $small ? 'the settings and timed jobs' : '', $own ? ( 1 === count( $own ) ? 'the folder' : 'the folders' ) . ' wp-content/' . implode( ' and wp-content/', $own ) : '' ) ) ) . ' now, with a copy for 30 days.' . $why . $dark . $list, $fix );
		}
		if ( $heavy || ( $light && $late ) ) {
			// Asked once for all of it. InnoDB forgets the times at each start, so for many websites nobody knows them.
			$ask  = $late || $dark ? ' Is ' . $p['name'] . ' still installed somewhere that uses ' . $has['where'] . '? Then do not delete it.' : '';
			$copy = 'GuardNgin makes a copy first, compares it, tests the website, and keeps the copy for 30 days, so Undo puts everything back.';
			$late = $late ? ' After ' . $p['name'] . ' went: ' . $t::join( $late, 6 ) . '.' : '';
			return $t::item( $id, 'ask', $title, 'No plugin, theme or loader file names it.' . $late . $dark . $ask . ' ' . $copy . $list, $fix ) + array( 'confirm' => 'Delete what ' . $p['name'] . ' left behind? No plugin and no design here uses it.' . $ask . ' A copy stays for 30 days.' );
		}
		if ( ! $light ) {
			return $t::item( $id, 'info', $title, 'Somebody ignores the point about tables or folders of removed plugins, so they stay.' . $list );
		}
		// fix-160-wait: the night of that day looks, not only the next complete round.
		$next = $blind || ( $off && ! $off['until'] ) ? 0 : max( $from, $off ? $off['until'] : 0 );
		return ( $next ? array( 'waits' => array( 'until' => $next ) ) : array() ) + $t::item( $id, 'info', $title, 'No plugin, theme or loader file names it. GuardNgin deletes it by itself at night, ' . ( $from <= time() ? ( $off ? 'when it tries again after ' . wp_date( 'Y-m-d', max( time(), $off['until'] ) ) : 'the next time it looks' ) : 'from ' . wp_date( 'Y-m-d', $from ) . ' on, because the plugin may come back until then' ) . ', with a copy for 30 days.' . $dark . $list );
	}

	/**
	 * Numbers in words.
	 *
	 * @param array $n tables, folders, options, jobs.
	 * @return string
	 */
	public static function count( $n ) {
		$say = array();
		foreach ( array( 'tables' => 'table', 'folders' => 'folder', 'options' => 'setting', 'jobs' => 'timed job' ) as $kind => $word ) {
			if ( ! empty( $n[ $kind ] ) ) {
				$say[] = $n[ $kind ] . ' ' . $word . ( 1 === $n[ $kind ] ? '' : 's' );
			}
		}
		$last = array_pop( $say );
		return $say ? implode( ', ', $say ) . ' and ' . $last : (string) $last;
	}

	/**
	 * After a job: the point says at once how it is now. Who uses it was looked at a moment ago.
	 *
	 * @param string $slug Name in the list.
	 */
	public static function refresh( $slug ) {
		GuardNgin_Clean_Proof::forget();
		if ( GuardNgin_Clean_Moved::is( $slug ) ) {
			$item = GuardNgin_Clean_Moved::over( $slug );
			$item && self::replace( $item['id'], $item );
			return;
		}
		// lane 156: the points about plugins and themes.
		if ( GuardNgin_Goes::is( $slug ) || GuardNgin_Goes::whole( $slug ) ) {
			GuardNgin_Goes::refresh( $slug );
			if ( GuardNgin_Goes::is( $slug ) ) {
				return;
			}
		}
		if ( GuardNgin_Clean_List::WORKER === $slug ) {
			$items = self::managewp();
			$item  = $items ? $items[0] : GuardNgin_Tools::item( 'house-managewp', 'ok', 'ManageWP is not on this website any more' );
			self::replace( 'house-managewp', $item );
			if ( GuardNgin_Clean::has_worker() ) {
				return;
			}
		}
		$has = GuardNgin_Clean_Proof::gone( $slug ) ? GuardNgin_Clean_Proof::found( $slug ) : null;
		if ( null !== $has ) {
			$p = GuardNgin_Clean_List::one( $slug );
			self::replace( self::ID . $slug, array_filter( $has ) ? self::item( $slug, self::able( $slug, $has ) ) : GuardNgin_Tools::item( self::ID . $slug, 'ok', $p['name'] . ' is gone, and nothing of it is left' ) );
		}
	}

	/**
	 * Change a point that is there. A new one comes with the next check.
	 *
	 * @param string $id   Point.
	 * @param array  $item Item.
	 */
	private static function replace( $id, $item ) {
		$all = GuardNgin_Results::results();
		if ( isset( $all['housekeeping']['items'] ) && in_array( $id, array_column( $all['housekeeping']['items'], 'id' ), true ) ) {
			GuardNgin_Results::replace( 'housekeeping', $item );
		}
	}
}
