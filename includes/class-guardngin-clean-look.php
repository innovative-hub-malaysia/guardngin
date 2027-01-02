<?php
/**
 * The points about what removed plugins left behind, for "Housekeeping". One for each plugin.
 *
 * - nobody uses it: GuardNgin deletes it by itself at night, whoever removed the plugin (lane rests-self). Tables and folders after 7 days.
 * - somebody still names it, nobody can say it, there is an open sign of a break-in, or a person put it back: only shown.
 * - it cannot be copied, or a file is in it that the plugin did not write: a fact for our team.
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
	 * @return array The same, and stay: what it is => why it stays, and late and calm, see GuardNgin_Clean::late().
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
			return self::ours( $slug, $list );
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
		if ( $off && ! $off['until'] ) {
			// lane rests-self: the try has shown that it does not fit into a copy, and the next one would show the same.
			return self::ours( $slug, 'GuardNgin tried it on ' . wp_date( 'Y-m-d', $off['time'] ) . ': ' . $off['message'] . $list );
		}
		$stays = $has['tables'] && GuardNgin_Clean_Proof::kept( $slug, 'tables' );
		if ( $stays ) {
			$n['tables'] = 0;
			if ( ! array_filter( $n ) ) {
				return $t::item( $id, 'info', $title, 'Somebody ignores the point about tables of removed plugins, so they stay.' . $list );
			}
		}
		// lane rests-self: all of it goes by itself, whoever removed the plugin.
		$from  = GuardNgin_Clean_Proof::rest( GuardNgin_Clean::since( $slug ) );
		$blind = array_key_exists( 'late', $has ) && null === $has['late'];
		$late  = empty( $has['late'] ) ? array() : $has['late'];
		$calm  = empty( $has['calm'] ) ? 0 : $has['calm'];
		if ( ! $from && ! $calm && ! $late && ! $blind && ! $off && self::is_night() ) {
			$why = '';
			foreach ( $has['folders'] as $path ) {
				$why .= isset( GuardNgin_Clean_List::SAFE[ $path ] ) ? ' In wp-content/' . $path . ': ' . GuardNgin_Clean_List::SAFE[ $path ] . '.' : '';
			}
			return $t::item( $id, 'fix', $title, 'No plugin, theme or loader file names it. GuardNgin deletes ' . self::count( $n ) . ' now, with a copy for 30 days.' . $why . $list, $fix );
		}
		$when = $from ? 'from ' . wp_date( 'Y-m-d', $from ) . ' on, because the plugin may come back until then' : 'the next time it looks';
		if ( $calm ) {
			$from = $calm;
			$when = 'from ' . wp_date( 'Y-m-d', $from ) . ' on. Another website can use the same tables or folders, so GuardNgin looks for ' . GuardNgin_Clean::CALM . ' days if somebody still writes into them';
		}
		if ( $late ) {
			$when = 'from ' . wp_date( 'Y-m-d', $from ) . ' on. Somebody wrote into it after ' . $p['name'] . ' went, or the website was moved: ' . $t::join( $late, 6 ) . '. So it waits until nobody has done that for ' . GuardNgin_Clean::CALM . ' days';
		}
		if ( $off ) {
			$from = max( $from, $off['until'] );
			$when = 'when it tries again after ' . wp_date( 'Y-m-d', $from );
		}
		// fix-160-wait: the night of that day looks, not only the next complete round.
		return ( $blind ? array() : array( 'waits' => array( 'until' => $from ) ) ) + $t::item( $id, 'info', $title, 'No plugin, theme or loader file names it. GuardNgin deletes it by itself at night, ' . $when . ', with a copy for 30 days.' . $list );
	}

	/**
	 * lane rests-self. Something stays, and only our team can do something about it. It is no notice in wp-admin: the command line has it under
	 * "team", and the report as a fact.
	 *
	 * @param string $slug Name in the list.
	 * @param string $say  What stays, and why.
	 * @return array Item.
	 */
	private static function ours( $slug, $say ) {
		$name  = GuardNgin_Clean_List::one( $slug )['name'];
		$facts = GuardNgin_Clean_Proof::kept( $slug ) ? array() : array( 'facts' => array( self::ID . $slug => $name . ' is gone, but it left something that GuardNgin does not touch' ) );
		return GuardNgin_Tools::item( self::ID . $slug, 'ok', $name . ' is not on this website any more' ) + array( 'team' => trim( $say ) ) + $facts;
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
