<?php
/**
 * What the dashboard shows: how many things to do, "Needs you now", "To do", "Recommendation", "Notice", the pictures, and all areas
 * with their state.
 *
 * A point is one item of a check. A thing is what a person sees: points with the same words are one thing. What GuardNgin does by
 * itself is no thing to do. What a check could not look at (GuardNgin_Runner::is_gap) is none for a week, but it is not fine either.
 *
 * What a person in wp-admin cannot solve is no thing to do here ("who", see GuardNgin_Tools::who): what only the client can say is a
 * recommendation, what our team solves is a notice. The page never says whose work a notice is: the command line and the report do. Only
 * what is urgent keeps its group, whoever solves it: a sign of a break-in, enquiries that get lost, a website that visitors cannot open.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once GUARDNGIN_DIR . 'includes/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-facts.php';
require_once __DIR__ . '/class-guardngin-works.php'; // lane clean-progress

/**
 * Class GuardNgin_Board
 */
class GuardNgin_Board {

	/** Everything is checked once a week. A result that is older than this many days says nothing about today. */
	const OLD = 8;

	/** Details of more lines than this, or of more points, are behind "Details". */
	const SHORT = 12;

	/** Points whose first sentence is a list of pages that a person has to open: links in place of the title of the check. */
	const OPEN = array( 'speed-phones' );

	/** The places of the dashboard, in the menu at its side, and their drawings. What is urgent or to do is always in the first one. */
	const PLACES   = array( 'overview' => 'Overview', 'recommendations' => 'Recommendations', 'pictures' => 'Images' );
	const TITLES   = array( 'overview' => 'Overview', 'recommendations' => 'Recommendations', 'pictures' => 'Image Optimization' );
	const DRAWINGS = array( 'overview' => 'overview', 'recommendations' => 'idea', 'pictures' => 'pictures' );

	/** On a phone the menu is one line, and the whole name would push the last one out of it. */
	const SHORTER = array( 'recommendations' => 'Ideas' );

	/** A page of its own that stands in the same menu, after the places. */
	const PAGE = 'redirects';

	/**
	 * lane 155. The words of a check that repairs too: its button, and what the page says meanwhile. The button has this name in steps
	 * too, see GN_CHECK in tests/make-words.php. {n} = number of the part, {all} = how many there are, {done} = repairs so far.
	 */
	const CHECK  = 'Check and fix';
	const GOING  = 'Now: {name}, {n} of {all}.';
	const FIXING = 'Last step: repairing what was found, {done} done.';
	const ENDING = 'Last step: repairing what was found.'; // lane look156
	const STAY   = 'Keep this page open.';

	/** lane 155. A point that is solved outside of WordPress: where => words. All others say nothing, it would be the same line everywhere. */
	const CAN = array( 'hosting' => 'For the hosting', 'dns' => 'For the domain' );

	/** Where the page says how far a check is. */
	const PROGRESS = '<p id="gn-progress" role="status" aria-live="polite"></p>';

	/**
	 * The results as this page needs them. A status or a fix that this version does not know (a check from another version) gives
	 * no warning and is never fine: it counts as not checked.
	 *
	 * @return array
	 */
	private static function results() {
		$fixes = GuardNgin_Fixes::all();
		$all   = GuardNgin_Results::results();
		foreach ( $all as $id => $r ) {
			foreach ( $r['items'] as $n => $i ) {
				if ( GuardNgin_Tools::team_only( $i ) ) { // lane less-notices: a client can do nothing with it.
					unset( $all[ $id ]['items'][ $n ] );
					$all[ $id ]['apart'] = true;
					continue;
				}
				if ( ! in_array( $i['status'], array( 'ok', 'info', 'tip', 'fix', 'ask' ), true ) ) {
					$i = array( 'status' => 'info', 'unknown' => 'try' ) + $i;
				}
				if ( $i['fix'] && ! isset( $fixes[ $i['fix'] ] ) ) {
					$i = array( 'fix' => '', 'status' => 'fix' === $i['status'] ? 'ask' : $i['status'] ) + $i;
				}
				if ( isset( $i['fixes'] ) ) {
					$i['fixes'] = array_values( array_filter( $i['fixes'], static function ( $fix ) use ( $fixes ) {
						return isset( $fixes[ $fix ] );
					} ) );
				}
				$all[ $id ]['items'][ $n ] = $i;
			}
		}
		$late = $all ? GuardNgin_Schedule::late() : null; // lane at-once: no round can find this point, so the page asks. It is never kept.
		if ( $late ) {
			$id                  = isset( $all['errors'] ) ? 'errors' : key( $all );
			$all[ $id ]['items'] = array_values( wp_list_filter( $all[ $id ]['items'], array( 'id' => 'errors-timer' ), 'NOT' ) );

			$all[ $id ]['items'][] = $late;
		}
		return $all;
	}

	/**
	 * Points that no check could look at.
	 *
	 * @param array $results Results.
	 * @param bool  $long    True = for more than a week, so it is for a person. False = GuardNgin tries again by itself.
	 * @return array Items with their module, without the ignored ones.
	 */
	private static function gaps( $results, $long ) {
		$out = array();
		foreach ( $results as $module => $r ) {
			foreach ( $r['items'] as $i ) {
				if ( GuardNgin_Runner::is_gap( $i ) && GuardNgin_Runner::is_stuck( $i ) === $long && ! in_array( $i['id'], GuardNgin_Results::ignored(), true ) ) {
					$out[] = array( 'module' => $module ) + $i;
				}
			}
		}
		return $out;
	}

	/**
	 * Does nobody know if this is fine? GuardNgin could not look, did not come to the end, or nobody has looked yet. This is the one rule
	 * for it: such a point is often a notice, because nobody here can change it, and still the page never says "All caught up!" then.
	 * What nobody can ever check on this website is not meant: its area says that.
	 *
	 * @param array $i Item.
	 * @return bool
	 */
	private static function is_dark( $i ) {
		if ( 'ok' === $i['status'] || ( isset( $i['unknown'] ) && 'never' === $i['unknown'] ) ) {
			return false;
		}
		return GuardNgin_Runner::blind( array( $i ) ) || GuardNgin_Words::look( $i['id'], $i['title'], $i['detail'] )['dark'];
	}

	/**
	 * These points, without the ignored ones and without the gaps, which have words of their own.
	 *
	 * @param array $results Results.
	 * @return array Items with their module.
	 */
	private static function dark( $results ) {
		$out = array();
		foreach ( $results as $module => $r ) {
			foreach ( $r['items'] as $i ) {
				if ( self::is_dark( $i ) && ! GuardNgin_Runner::is_gap( $i ) && ! in_array( $i['id'], GuardNgin_Results::ignored(), true ) ) {
					$out[] = array( 'module' => $module ) + $i;
				}
			}
		}
		return $out;
	}

	/**
	 * For how many days was a part not checked?
	 *
	 * @param array $r Result of a module.
	 * @return int 0 = the result is young enough. -1 = nobody knows.
	 */
	private static function old( $r ) {
		if ( empty( $r['time'] ) ) {
			return -1;
		}
		return $r['time'] < time() - self::OLD * DAY_IN_SECONDS ? (int) floor( ( time() - $r['time'] ) / DAY_IN_SECONDS ) : 0;
	}

	/**
	 * Parts that did not finish in the last round that a person started, and that no check finished after it.
	 *
	 * @param array $results Results.
	 * @return array Modules.
	 */
	private static function stopped( $results ) {
		foreach ( array_reverse( GuardNgin_Runner::history() ) as $round ) {
			if ( empty( $round['kind'] ) ) {
				$out = array();
				foreach ( isset( $round['left'] ) ? (array) $round['left'] : array() as $id ) {
					if ( isset( $results[ $id ]['time'] ) && $results[ $id ]['time'] <= $round['time'] ) {
						$out[] = $id;
					}
				}
				return $out;
			}
		}
		return array();
	}

	/**
	 * Names of parts, as in a sentence.
	 *
	 * @param array $modules Modules.
	 * @return string
	 */
	private static function names( $modules ) {
		$all  = array_values( array_unique( array_map( array( 'GuardNgin_Words', 'area' ), $modules ) ) );
		$last = array_pop( $all );
		return ( $all ? implode( ', ', $all ) . ' and ' : '' ) . $last;
	}

	/**
	 * What is wrong with the checks themselves, as things to do.
	 *
	 * @param array $results Results of all modules.
	 * @return array Things.
	 */
	private static function unsure( $results ) {
		$out = array();
		$add = static function ( $key, $title, $names, $parts = array(), $who = 'you' ) use ( &$out ) {
			$say          = GuardNgin_Words::look( explode( '-', $key )[0], $title );
			$say['means'] = ( '' === $names ? '' : $names . '. ' ) . $say['means'];
			$out[]        = array( 'key' => $key, 'words' => $say, 'parts' => $parts, 'now' => false, 'rank' => 9, 'who' => $who );
		};
		// Right after an update a new part has no result yet. The complete check comes by itself, and the line at the top says so.
		$none = GuardNgin_Schedule::to_come( $results ) ? array() : GuardNgin_Runner::missing( $results );
		if ( $none ) {
			$add( 'not_told', 'Checks that did not run: ' . count( $none ), self::names( $none ) );
		}
		$last = self::last( $results );
		$old  = array_keys( array_filter( array_map( array( __CLASS__, 'old' ), $results ) ) );
		if ( $last && $last < time() - self::OLD * DAY_IN_SECONDS ) {
			$add( 'not_checked', 'Last check: ' . self::old( array( 'time' => $last ) ) . ' days ago', '' );
		} elseif ( $old ) {
			$add( 'not_checked', 'Parts without a check for more than a week: ' . count( $old ), count( $old ) < 6 ? self::names( $old ) : '' );
		}
		$stopped = array_diff( self::stopped( $results ), $old );
		if ( $stopped ) {
			$add( 'not_told-stopped', 'Checks that did not finish: ' . count( $stopped ), self::names( $stopped ) );
		}
		// Mostly the server does not let GuardNgin look, and nobody here can change that. The break-in check is never a quiet line,
		// and a point with a button (lane law), or one that says itself that it is for a person here, neither.
		$groups = array( 'you' => array(), 'team' => array() );
		foreach ( self::gaps( $results, true ) as $i ) {
			$groups[ 'hacked' === $i['module'] || isset( $i['answer'] ) || ( isset( $i['who'] ) && 'you' === $i['who'] ) ? 'you' : 'team' ][] = $i;
		}
		foreach ( $groups as $who => $gaps ) {
			$key = 'not_read' . ( 'team' === $who ? '-team' : '' );
			if ( 1 === count( $gaps ) ) {
				$add( $key, 'Not read for ' . (int) floor( ( time() - $gaps[0]['since'] ) / DAY_IN_SECONDS ) . ' days', rtrim( GuardNgin_Words::plain( $gaps[0]['title'] ), '. ' ), $gaps, $who );
			} elseif ( $gaps ) {
				// The signs of a break-in wait only two days.
				$week = max( array_column( $gaps, 'since' ) ) < time() - GuardNgin_Runner::PATIENCE * DAY_IN_SECONDS;
				$add( $key, 'Not read for ' . ( $week ? 'more than a week: ' : GuardNgin_Runner::PATIENCE_HACKED . ' days or more: ' ) . count( $gaps ), self::names( array_column( $gaps, 'module' ) ), $gaps, $who );
			}
		}
		return $out;
	}

	/**
	 * Time of the last check of anything.
	 *
	 * @param array $results Results.
	 * @return int
	 */
	private static function last( $results ) {
		$times = array( 0 );
		foreach ( $results as $r ) {
			$times[] = $r['time'];
			$times[] = isset( $r['part'] ) ? $r['part'] : 0;
		}
		return max( $times );
	}

	/**
	 * Does the fix of this point run without a person? Not when it stays round after round: then somebody has to look.
	 *
	 * @param array $i Item.
	 * @return bool
	 */
	private static function by_itself( $i ) {
		return 'fix' === $i['status'] && empty( $i['late'] ) && ! empty( GuardNgin_Fixes::all()[ $i['fix'] ]['auto'] );
	}

	/**
	 * Everything that needs something, as the page shows it.
	 *
	 * @param array $results Results of the runner.
	 * @param bool  $whole   All modules, so also say what is wrong with the checks themselves.
	 * @return array now, wait, idea, note: lists of things (words, parts, key, who). own: points that GuardNgin does by itself.
	 */
	public static function things( $results, $whole = true ) {
		$found = array();
		$own   = array();
		foreach ( GuardNgin_Runner::problems( $results ) as $i ) {
			if ( GuardNgin_Runner::is_gap( $i ) ) {
				continue; // Not found, only not looked at. See unsure().
			}
			if ( self::by_itself( $i ) && ! GuardNgin_Fixes::failed( $i['fix'] ) ) {
				$own[] = $i;
				continue;
			}
			$say = GuardNgin_Words::look( $i['id'], $i['title'], $i['detail'] );
			if ( ! empty( $i['late'] ) ) {
				// lane pictures-late: the words of this point promise it, and that is over.
				$say['means'] = trim( preg_replace( '~(?:^|\s)GuardNgin [^.]*by itself[^.]*\.~', '', $say['means'] ) . ' GuardNgin wanted to do this by itself, and it is still not done.' );
			}
			$key = $say['text'];
			if ( ! isset( $found[ $key ] ) ) {
				$found[ $key ] = array( 'key' => $i['id'], 'words' => $say, 'parts' => array(), 'now' => false, 'rank' => 9, 'who' => 'client' );
			}
			// Under one title the most work counts: one of them for a person here, and it is a thing to do.
			$who = GuardNgin_Tools::who( $i );
			if ( 'you' === $who || 'client' === $found[ $key ]['who'] ) {
				$found[ $key ]['who'] = $who;
			}
			// A sign of a break-in first, then a website that may be closed, then the rest of "now".
			if ( self::is_urgent( $i, $say ) ) {
				$found[ $key ]['now']  = true;
				$found[ $key ]['rank'] = min( $found[ $key ]['rank'], $say['sign'] ? 0 : ( 'security-home-page' === $i['id'] ? 1 : 2 ) );
			}
			$found[ $key ]['parts'][] = $i;
		}
		foreach ( $found as $key => $thing ) {
			// More of them under one title: then each one says it for itself, in the details.
			$seen = self::seen( $thing['parts'][0] );
			if ( $seen && 1 === count( $thing['parts'] ) ) {
				$found[ $key ]['words']['means'] = $seen . ' ' . $thing['words']['means'];
			}
		}
		// Nobody knows if these are fine. That is a thing to do, never "All caught up!".
		$found = array_merge( array_values( $found ), $whole && $results ? self::unsure( $results ) : array() );
		$out   = array( 'now' => array(), 'wait' => array(), 'idea' => array(), 'note' => array(), 'own' => $own );
		foreach ( GuardNgin_Runner::tips( $results ) as $i ) {
			// Its own title, also when two of them say the same: each one has its own message.
			$out['idea'][] = array( 'key' => $i['id'], 'words' => array( 'text' => GuardNgin_Words::plain( $i['title'] ) ), 'parts' => array( $i ), 'now' => false, 'rank' => 0, 'who' => 'client' );
		}
		foreach ( $found as $thing ) {
			$group = $thing['now'] ? 'now' : ( 'you' === $thing['who'] ? 'wait' : ( 'client' === $thing['who'] ? 'idea' : 'note' ) );
			if ( 'wait' === $group ) {
				// First what one click solves, last what is not for everybody.
				$thing['rank'] = self::one_click( $thing ) ? 0 : ( self::steps( $thing ) ? 1 : 2 );
			} elseif ( 'note' === $group ) {
				$thing['rank'] = self::is_first( $thing ) ? 0 : 1;
			}
			$out[ $group ][] = $thing;
		}
		$out['note'] = $whole ? self::one_law( $out['note'] ) : $out['note'];
		foreach ( array( 'now', 'wait', 'idea', 'note' ) as $group ) {
			$order = array_keys( $out[ $group ] ); // PHP 7.4 does not keep the order of equal ones.
			array_multisort( array_column( $out[ $group ], 'rank' ), $order, $out[ $group ] );
		}
		return $out;
	}

	/**
	 * lane 161-clear: what was not found about company details and privacy is one notice, not one for each point. The area still counts them.
	 *
	 * @param array $notes Things of the group "note".
	 * @return array
	 */
	private static function one_law( $notes ) {
		$law = array_filter( $notes, static function ( $thing ) {
			return ! preg_grep( '~^law-(?!country$)~D', array_column( $thing['parts'], 'id' ), PREG_GREP_INVERT );
		} );
		if ( count( $law ) < 2 ) {
			return $notes;
		}
		$parts = array_merge( array(), ...array_column( $law, 'parts' ) );
		$at    = key( $law );

		$notes[ $at ] = array( 'key' => 'law', 'words' => array( 'text' => 'Company details and privacy: ' . count( $parts ) . ' things to look at', 'means' => '' ), 'parts' => $parts, 'whole' => true ) + $notes[ $at ];
		return array_values( array_diff_key( $notes, array_diff_key( $law, array( $at => true ) ) ) );
	}

	/**
	 * What is new about a sign of a break-in that stays, because no check has given an answer since.
	 *
	 * @param array $i Item.
	 * @return string Empty for every other point.
	 */
	private static function seen( $i ) {
		if ( ! isset( $i['unseen'] ) && ! isset( $i['other'] ) ) {
			return '';
		}
		$time = isset( $i['time'] ) ? $i['time'] : ( isset( $i['unseen'] ) ? $i['unseen'] : time() );
		$day  = wp_date( $time > time() - 300 * DAY_IN_SECONDS ? 'j F' : 'j F Y', $time );
		return 'Seen on ' . $day . '. ' . ( isset( $i['other'] ) ? 'The last check found something else here: ' . rtrim( GuardNgin_Words::plain( $i['other'] ), '. ' ) . '.' : 'GuardNgin could not look again since.' );
	}

	/**
	 * Fixes that a person can start at these points. Also a careful one that GuardNgin does by itself, because that waits for the night.
	 *
	 * @param array $parts Items.
	 * @return array Fix => its item.
	 */
	private static function fixes( $parts ) {
		$out = array();
		foreach ( $parts as $i ) {
			// A question to a person has a button for each answer. lane 156: "Keep" is there too while GuardNgin does the rest by itself.
			// lane back: also when the first answer is something that no button can do.
			$list = $i['fix'] && ( ! self::by_itself( $i ) || GuardNgin_Fixes::failed( $i['fix'] ) || GuardNgin_Fixes::question( $i['fix'] ) ) ? array( $i['fix'] ) : array();
			foreach ( array_merge( $list, isset( $i['fixes'] ) ? $i['fixes'] : array() ) as $fix ) {
				$out += array( $fix => $i );
			}
		}
		return $out;
	}

	/**
	 * Is one button all there is to do? Then it stands in the row.
	 *
	 * @param array $thing Thing.
	 * @return bool
	 */
	private static function one_click( $thing ) {
		$steps = $thing['words']['steps'];
		return $steps && isset( $steps[0]['do'] ) && 'fix' === $steps[0]['do'] && 1 === count( self::fixes( $thing['parts'] ) );
	}

	/**
	 * Steps of a thing that fit now: "Press Fix" only with a button, "no button?" only without one.
	 *
	 * @param array $thing Thing.
	 * @return array Empty: it is only for who decides.
	 */
	private static function steps( $thing ) {
		$fix = (bool) self::fixes( $thing['parts'] );
		$any = $fix || array_filter( array_column( $thing['parts'], 'update' ) ); // lane 157: the buttons for updates count too.
		$out = array();
		foreach ( $thing['words']['steps'] as $step ) {
			if ( ( ! $any || empty( $step['free'] ) ) && ( $fix || ! isset( $step['do'] ) || 'fix' !== $step['do'] ) ) {
				$out[] = $step;
			}
		}
		return array( GuardNgin_Words::US ) === array_column( $out, 'text' ) ? array() : $out;
	}

	/**
	 * A number of things, with the right word.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	public static function count( $n ) {
		return $n ? $n . ( 1 === $n ? ' thing to do' : ' things to do' ) : 'All caught up!';
	}

	/**
	 * A time in words.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	public static function when( $time ) {
		$day = wp_date( 'Y-m-d', $time );
		$say = array( wp_date( 'Y-m-d' ) => 'today', wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) => 'yesterday' );
		return ( isset( $say[ $day ] ) ? $say[ $day ] : 'on ' . wp_date( 'j M Y', $time ) ) . ' at ' . wp_date( 'H:i', $time );
	}

	/**
	 * Does this point need somebody now?
	 *
	 * @param array      $i   Item.
	 * @param array|null $say Its words, when they are known already.
	 * @return bool
	 */
	private static function is_urgent( $i, $say = null ) {
		$say = $say ? $say : GuardNgin_Words::look( $i['id'], $i['title'], $i['detail'] );
		return $say['sign'] || $say['now'] || ( ( ! empty( $i['now'] ) || in_array( $i['id'], GuardNgin_Events::URGENT, true ) ) && empty( $i['calm'] ) && ! isset( $i['unknown'] ) );
	}

	/**
	 * A number with its words.
	 *
	 * @param int    $n    Number.
	 * @param string $one  For one.
	 * @param string $more For more.
	 * @return string
	 */
	private static function n( $n, $one, $more ) {
		return $n . ' ' . ( 1 === $n ? $one : $more );
	}

	/**
	 * Title, line and ring at the top. "All caught up!" stands there only when nothing is to do and every check could look. When one could
	 * not, or when the check after an update is still to come, it is "Nothing to do", and the line says why. Recommendations and notices stand
	 * below: they are nothing to do, and this line does not speak about them. As long as a known hole is open it is "Nothing to do" too,
	 * also when GuardNgin closes it by itself: a row under "Notice" says more.
	 *
	 * @param array $all    Results.
	 * @param array $things Things.
	 * @return array title, line, ring (see GuardNgin_UI::ring()).
	 */
	private static function top( $all, $things ) {
		$why  = GuardNgin_Schedule::to_come( $all );
		$why .= $why ? ' ' : '';
		$time = self::last( $all );
		// When the complete check is still to come, the line has said already when that is.
		$last = rtrim( ( $time ? 'Last check ' . self::when( $time ) . '. ' : 'Nobody knows when the last check was. ' ) . ( $why ? GuardNgin_Schedule::halted() : GuardNgin_Schedule::words() ) );
		$now  = count( $things['now'] );
		$n    = $now + count( $things['wait'] );
		if ( $n ) {
			return array( self::count( $n ), ( $now ? ( 1 === $n ? 'It is urgent. ' : self::n( $now, 'of them is urgent. ', 'of them are urgent. ' ) ) : '' ) . $why . $last, $n );
		}
		$skip   = self::skipped( $all );
		$signs  = count( array_filter( $skip, array( 'GuardNgin_Results', 'is_sign' ) ) );
		$urgent = 0;
		foreach ( $skip as $i ) {
			$urgent += ! GuardNgin_Results::is_sign( $i ) && ! GuardNgin_Runner::is_gap( $i ) && self::is_urgent( $i ) ? 1 : 0;
		}
		// Also those that wait for more than a week: they are a notice, and nobody has looked at them all the same.
		$gaps  = array_unique( array_column( array_merge( self::gaps( $all, false ), self::gaps( $all, true ) ), 'module' ) );
		$why  .= $gaps ? self::n( count( $gaps ), 'part', 'parts' ) . ' could not be checked. GuardNgin tries again with the next check. ' : '';
		$dark  = array_unique( array_diff( array_column( self::dark( $all ), 'module' ), $gaps ) );
		$why  .= $dark ? 'Not everything is checked in ' . self::names( $dark ) . '. ' : '';
		$last  = $why . $last;
		if ( $signs ) {
			return array( self::n( $signs, 'sign of a break-in was ignored', 'signs of a break-in were ignored' ), ( $urgent ? self::n( $urgent, 'more urgent point was ignored. ', 'more urgent points were ignored. ' ) : '' ) . $last, $signs + $urgent );
		}
		if ( $urgent ) {
			return array( self::n( $urgent, 'urgent point was ignored', 'urgent points were ignored' ), $last, $urgent );
		}
		$last .= self::left_out( $skip );
		$hole  = isset( $all['updates']['items'] ) && preg_grep( '~^updates-hole-~', array_column( $all['updates']['items'], 'id' ) ); // lane 157
		return $why || $hole || ! $time || array_filter( $skip, array( __CLASS__, 'is_dark' ) ) ? array( 'Nothing to do', $last, '0' ) : array( self::count( 0 ), $last, '' );
	}

	/**
	 * How many points are ignored, and where.
	 *
	 * @param array $skip From skipped().
	 * @return string A space and a sentence, or empty.
	 */
	private static function left_out( $skip ) {
		return $skip ? ' ' . self::n( count( $skip ), 'point', 'points' ) . ' in ' . self::names( array_column( $skip, 'module' ) ) . ( 1 === count( $skip ) ? ' is' : ' are' ) . ' ignored.' : '';
	}

	/**
	 * The sentence at the top.
	 *
	 * @param array $all Results.
	 * @param array $top From top().
	 * @return string HTML, escaped.
	 */
	private static function say( $all, $top ) {
		return $all ? '<h1 tabindex="-1">' . esc_html( $top[0] ) . '</h1><p>' . esc_html( $top[1] ) . '</p>' : '<h1 tabindex="-1">Not checked yet</h1><p>The first check takes some minutes. Keep the page open until it is finished.</p>';
	}

	/**
	 * lane 155. What the last check has repaired, and what it could not repair yet.
	 *
	 * @param array $own Points that GuardNgin does by itself.
	 * @return string HTML, escaped. Empty = it has repaired nothing, and nothing waits.
	 */
	private static function did( $own ) {
		$rounds = GuardNgin_Runner::history();
		$n      = $rounds && isset( end( $rounds )['did'] ) ? (int) end( $rounds )['did'] : 0;
		$waits  = 0;
		$night  = 0;
		$rests  = 0; // lane round-dies
		foreach ( $own as $i ) {
			if ( ! empty( $i['rests'] ) ) {
				++$rests;
			} elseif ( ! empty( $i['held'] ) && empty( $i['at_night'] ) ) {
				++$waits;
			} elseif ( ! empty( $i['held'] ) || GuardNgin_Fixes::question( $i['fix'] ) ) {
				++$night;
			}
		}
		$say = array();
		if ( $n ) {
			$say[] = 'GuardNgin fixed ' . self::n( $n, 'thing', 'things' ) . '.';
		}
		if ( $waits ) {
			$say[] = ( $n ? $waits . ( 1 === $waits ? ' waits' : ' wait' ) : self::n( $waits, 'repair waits', 'repairs wait' ) ) . ', because ' . GuardNgin_Breaks::why() . '.';
		}
		if ( $rests ) {
			$say[] = ( $say ? $rests . ( 1 === $rests ? ' rests' : ' rest' ) : self::n( $rests, 'repair rests', 'repairs rest' ) ) . ', and ' . ( 1 === $rests ? 'its line says' : 'their lines say' ) . ' why.';
		}
		if ( $night ) {
			$say[] = ( $say ? $night . ( 1 === $night ? ' comes' : ' come' ) : self::n( $night, 'repair comes', 'repairs come' ) ) . ' in the next night.';
		}
		return $say ? '<p class="gn-did">' . esc_html( implode( ' ', $say ) ) . ( $n ? ' <a class="gn-go" href="' . esc_url( GuardNgin_UI::url( 'history' ) . '&place=fixes' ) . '">See what it did' . GuardNgin_UI::arrow( 15 ) . '</a>' : '' ) . '</p>' : '';
	}

	/**
	 * Address of a place of the dashboard.
	 *
	 * @param string $place One of PLACES.
	 * @param string $row   Key of a row that is open there, see admin.js.
	 * @return string Not escaped.
	 */
	public static function url( $place, $row = '' ) {
		return admin_url( 'admin.php?page=' . GuardNgin_UI::MENU . ( 'overview' === $place ? '' : '&place=' . $place ) . ( '' === $row ? '' : '#' . $row ) );
	}

	/**
	 * The menu at the side of the dashboard, and of the page Redirects. A number there is a label for something that waits: ideas for the
	 * client, and things to do about redirects.
	 *
	 * @param string     $at     One of PLACES, or PAGE.
	 * @param array|null $things From things(). Null = not known yet.
	 * @return string HTML, escaped.
	 */
	public static function side( $at, $things = null ) {
		$things = null === $things ? self::things( self::results() ) : $things;
		$pages  = GuardNgin_UI::pages();
		$side   = array();
		$n      = array( 'recommendations' => count( $things['idea'] ), self::PAGE => 0 );
		foreach ( array_merge( $things['now'], $things['wait'] ) as $thing ) {
			$n[ self::PAGE ] += preg_grep( '~^(?:redirect-|content-404$)~', array_column( $thing['parts'], 'id' ) ) ? 1 : 0;
		}
		foreach ( self::PLACES as $place => $name ) {
			$side[ $place ] = array( 'url' => self::url( $place ), 'icon' => GuardNgin_UI::ic( self::DRAWINGS[ $place ] ), 'name' => $name, 'short' => isset( self::SHORTER[ $place ] ) ? self::SHORTER[ $place ] : '' );
		}
		if ( isset( $pages[ self::PAGE ] ) ) {
			$side[ self::PAGE ] = array( 'url' => GuardNgin_UI::url( self::PAGE ), 'icon' => GuardNgin_UI::ic( self::PAGE ), 'name' => $pages[ self::PAGE ]['title'] );
		}
		foreach ( $side as $place => $entry ) {
			$side[ $place ] += array( 'on' => $place === $at, 'count' => empty( $n[ $place ] ) ? '' : $n[ $place ], 'new' => true );
		}
		return GuardNgin_UI::side( 'Dashboard', $side );
	}

	/**
	 * One place of the dashboard, with the menu at its side. After every click the page gets it anew.
	 *
	 * @param string $at One of PLACES. Everything else is the first one.
	 * @return string HTML, escaped.
	 */
	public static function board( $at = '' ) {
		$at     = isset( self::PLACES[ $at ] ) ? $at : 'overview';
		$all    = self::results();
		$things = self::things( $all );
		$rounds = GuardNgin_Runner::history();
		if ( 'overview' === $at ) {
			$html = self::overview( $all, $things );
		} else {
			$html = '<div class="gn-part-head"><h1 tabindex="-1">' . esc_html( self::TITLES[ $at ] ) . '</h1>' . self::PROGRESS . '</div>';
			if ( $all ) {
				$html .= 'pictures' === $at ? self::pictures( $all ) : self::ideas( $things['idea'] );
			} else {
				$html .= self::nothing( 'Not checked yet. Press "' . self::CHECK . '" in the overview.' );
			}
		}
		return '<div class="gn-places" data-place="' . $at . '" data-round="' . (int) ( $rounds ? end( $rounds )['time'] : 0 ) . '">' . self::side( $at, $things ) . '<div class="gn-parts">' . $html . '</div></div>';
	}

	/**
	 * A place with nothing in it: one calm line.
	 *
	 * @param string $text Text.
	 * @return string HTML, escaped.
	 */
	private static function nothing( $text ) {
		return '<div class="gn-card gn-empty"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * The first place: how the website is, what needs somebody, and all areas.
	 *
	 * @param array $all    Results.
	 * @param array $things Things.
	 * @return string HTML, escaped.
	 */
	private static function overview( $all, $things ) {
		$top    = $all ? self::top( $all, $things ) : array();
		$run    = self::run();
		$html   = $run ? self::running( $run, true ) : '<div class="gn-card gn-top">' . ( $all ? GuardNgin_UI::ring( $top[2] ) : '' ) . '<div class="gn-top-text">' . self::say( $all, $top ) . ( $all ? self::did( $things['own'] ) : '' ) . '<div class="gn-btns"><button type="button" class="gn-btn' . ( $all ? '' : ' gn-main' ) . '" data-do="all">' . self::CHECK . '</button>' . self::see( $top, $things ) . '</div>' . self::PROGRESS . '</div></div>';
		$html .= GuardNgin_Works::card(); // lane clean-progress
		foreach ( array( 'now', 'wait' ) as $group ) {
			if ( $things[ $group ] ) {
				$html .= '<section class="gn-part"><div class="gn-part-head"><h2>' . esc_html( GuardNgin_UI::GROUPS[ $group ] ) . '</h2></div><div class="gn-card gn-list">';
				foreach ( $things[ $group ] as $k => $thing ) {
					$html .= self::thing( $thing, $group, 'now' === $group && 0 === $k );
				}
				$html .= '</div></section>';
			}
		}
		return $all ? $html . self::notices( $things['note'], $things['own'], self::closes( $all ) ) . self::areas( $all, $things, $run ? $run['states'] : array() ) : $html;
	}

	/**
	 * lane look156. Where a check is that runs by itself at this moment.
	 *
	 * @return array done, all, text, and states: area => its state as HTML. Empty = none runs.
	 */
	public static function run() {
		$at = GuardNgin_Runner::place();
		if ( ! $at ) {
			return array();
		}
		$all     = count( $at['all'] );
		$done    = $all - count( $at['todo'] );
		$states  = array();
		$results = self::results();
		foreach ( $at['all'] as $id ) {
			$r             = isset( $results[ $id ] ) ? array( $id => $results[ $id ] ) : array();
			$n             = array_search( $id, $at['todo'], true );
			$states[ $id ] = false === $n ? GuardNgin_UI::state( ...self::state( $id, $results, self::things( $r, false ) ) ) : self::turn( 0 === $n );
		}
		return array(
			'done'   => $done,
			'all'    => $all,
			'text'   => $at['todo'] ? strtr( self::GOING, array( '{name}' => GuardNgin_Words::area( $at['todo'][0] ), '{n}' => $done + 1, '{all}' => $all ) ) : self::ENDING,
			'states' => $states,
		);
	}

	/**
	 * lane look156. State of an area while a check runs: it is its turn, or it waits.
	 *
	 * @param bool $now Is it its turn?
	 * @return string HTML.
	 */
	public static function turn( $now ) {
		return $now ? '<span class="gn-is gn-is-run"><i class="gn-turn" aria-hidden="true"></i>Checking</span>' : '<span class="gn-is gn-is-wait">Waiting</span>';
	}

	/**
	 * lane look156. The card at the top while a check runs. admin.js puts it there too, and changes only its numbers: what moves must not
	 * start again. The button is not there: a second check would only wait for this one.
	 *
	 * @param array $run  See run().
	 * @param bool  $self Does it run by itself? Then nobody has to wait for it.
	 * @return string HTML, escaped.
	 */
	public static function running( $run = array( 'done' => 0, 'all' => 1, 'text' => '' ), $self = false ) {
		$ring = '<svg width="124" height="124" viewBox="0 0 124 124" fill="none" stroke-width="5" stroke-linecap="round"><circle class="gn-track" cx="62" cy="62" r="58"/><circle class="gn-fill" cx="62" cy="62" r="58" pathLength="100" stroke-dasharray="100" stroke-dashoffset="' . ( 100 - (int) round( 100 * $run['done'] / $run['all'] ) ) . '"/><circle class="gn-run" cx="62" cy="62" r="58"/></svg>';
		return '<div class="gn-card gn-top gn-running"' . ( $self ? ' data-self' : '' ) . '><div class="gn-ring" aria-hidden="true">' . $ring . '<span>' . (int) min( $run['done'] + 1, $run['all'] ) . '</span></div><div class="gn-top-text"><h1 tabindex="-1">Checking and repairing</h1><p class="gn-now">' . esc_html( $run['text'] ) . '</p><p>' . ( $self ? 'This check runs by itself. You can close this page.' : self::STAY ) . '</p>' . str_replace( '<p ', '<p class="screen-reader-text" ', self::PROGRESS ) . '</div></div>';
	}

	/**
	 * lane look156. When nothing is to do, the card shows the way to what would be good to have. Not beside work, and not when a sign was
	 * ignored: that comes first.
	 *
	 * @param array $top    From top(), empty = not checked yet.
	 * @param array $things Things.
	 * @return string HTML, escaped.
	 */
	private static function see( $top, $things ) {
		return $top && ! $top[2] && $things['idea'] ? '<a class="gn-btn gn-see" href="' . esc_url( self::url( 'recommendations' ) ) . '">See recommendations</a>' : '';
	}

	/**
	 * A sentence of the table: **words** are strong.
	 *
	 * @param string $text Text.
	 * @return string HTML, escaped.
	 */
	private static function rich( $text ) {
		return preg_replace( '~\*\*(.+?)\*\*~', '<b>$1</b>', esc_html( $text ) );
	}

	/**
	 * A button.
	 *
	 * @param string $do    What it does.
	 * @param string $text  Its word.
	 * @param array  $data  data-... of the button.
	 * @param string $class Class.
	 * @param string $about What it is about, for a screen reader: more buttons on the page have the same word.
	 * @return string HTML, escaped.
	 */
	private static function button( $do, $text, $data = array(), $class = '', $about = '' ) {
		return '<button type="button" class="gn-btn' . ( $class ? ' ' . esc_attr( $class ) : '' ) . '"' . GuardNgin_UI::data( array( 'do' => $do ) + $data ) . '>' . esc_html( $text ) . self::about( $about ) . '</button>';
	}

	/**
	 * What a word on the page is about. Only a screen reader says it.
	 *
	 * @param string $about Text.
	 * @return string HTML, escaped.
	 */
	private static function about( $about ) {
		return '' === $about ? '' : '<span class="screen-reader-text">: ' . esc_html( $about ) . '</span>';
	}

	/**
	 * Button of a fix. A pop-up asks before it, in the words of GuardNgin_Words::ask(). What a point asks itself is about its first
	 * button: "Remove" and "Keep" are not the same.
	 *
	 * @param string $fix   Fix.
	 * @param array  $i     Item.
	 * @param string $class Class.
	 * @return string HTML, escaped.
	 */
	private static function fix_button( $fix, $i, $class = '' ) {
		$title = GuardNgin_Fixes::all()[ $fix ]['title'];
		$word  = GuardNgin_Words::button( $fix );
		$ask   = GuardNgin_Words::ask( $fix, isset( $i['confirm'] ) && $fix === $i['fix'] ? $i['confirm'] : '', $i['title'] );
		// "Fix" and "Turn off" are on more than one button. A title of a fix is there only once.
		return self::button( 'fix', $word, array( 'fix' => $fix, 'module' => $i['module'] ) + ( isset( $i['offer']['key'] ) ? array( 'item' => $i['offer']['key'] ) : array() ) /* lane lost */ + $ask, $class, $title === $word ? '' : GuardNgin_Words::look( $i['id'], $i['title'], $i['detail'] )['text'] );
	}

	/**
	 * One thing of "Needs you now" or "To do".
	 *
	 * @param array  $thing Thing.
	 * @param string $group now or wait.
	 * @param bool   $open  Is it open at the start?
	 * @return string HTML, escaped.
	 */
	private static function thing( $thing, $group, $open ) {
		$say   = $thing['words'];
		$fixes = self::fixes( $thing['parts'] );
		$used  = array();
		if ( self::one_click( $thing ) ) {
			$i      = reset( $fixes );
			$note   = $say['means'] . ( $say['line'] ? ' ' . $say['line'] : '' );
			$ignore = self::skip( $thing, $used, 'gn-later' );
			return '<div class="gn-row gn-act">' . GuardNgin_UI::sign( $group ) . '<details class="gn-about" data-key="' . esc_attr( $thing['key'] ) . '"><summary class="gn-who"><b><span class="screen-reader-text">' . esc_html( GuardNgin_UI::GROUPS[ $group ] ) . ': </span>' . esc_html( $say['text'] ) . '</b> <span>' . esc_html( $note ) . '</span>' . GuardNgin_UI::arrow() . '</summary>' . self::parts( $thing, $used ) . '</details>' . self::fix_button( key( $fixes ), $i ) . $ignore . '</div>';
		}
		$list = self::steps( $thing );
		$list = $list ? $list : array( array( 'text' => 'now' === $group ? GuardNgin_Words::US_NOW : GuardNgin_Words::US ) );
		$body = '';
		foreach ( $list as $n => $step ) {
			$under = self::under( $step, $thing, $fixes, $used );
			// One step needs no number.
			$body .= 1 === count( $list ) ? '<p class="gn-strong">' . self::rich( $step['text'] ) . '</p>' . $under : '<li><span class="gn-n">' . ( $n + 1 ) . '</span><div><p>' . self::rich( $step['text'] ) . '</p>' . $under . '</div></li>';
		}
		$body = 1 === count( $list ) ? $body : '<ol class="gn-steps">' . $body . '</ol>';
		$more = '';
		foreach ( isset( $used['fix'] ) ? array() : $fixes as $fix => $i ) {
			$more .= self::fix_button( $fix, $i, 1 === count( $fixes ) ? 'gn-main' : '' );
		}
		foreach ( $thing['parts'] as $i ) { // lane 157
			$more .= self::updates( $i, 'gn-main' );
		}
		$used['update'] = true;
		// Lane clean.
		$meant = implode( '', array_map( array( __CLASS__, 'meant' ), $thing['parts'] ) );
		if ( $meant ) {
			$more         .= $meant;
			$used['meant'] = true;
		}
		$kept = array_filter( $thing['parts'], array( 'GuardNgin_Results', 'is_kept' ) );
		if ( 1 === count( $kept ) ) {
			$more            .= self::repaired( reset( $kept ) );
			$used['repaired'] = true; // Two of them stand each at its own sign, with the details.
		}
		// lane law: the answers stand in the row, not under "Details".
		$law = implode( '', array_map( array( __CLASS__, 'law' ), $thing['parts'] ) );
		if ( $law ) {
			$more       .= $law;
			$used['law'] = true;
		}
		$more .= self::skip( $thing, $used );
		$facts = self::details( $thing, $used );
		// lane sells: whoever answers the question sees what GuardNgin saw, without opening "Details". join 160: short details are open anyway.
		foreach ( $thing['parts'] as $i ) {
			$body .= 0 === strpos( $facts, '<details' ) && GuardNgin_Sells::POINT === $i['id'] && preg_match( '~GuardNgin (?:saw|could not look at): .+$~s', $i['detail'], $m ) ? '<p class="gn-note">' . esc_html( $m[0] ) . '</p>' : '';
		}
		$body .= $facts . ( $more ? '<div class="gn-btns">' . $more . '</div>' : '' );
		$body .= GuardNgin_Help::ask( $say['text'] );
		return GuardNgin_UI::fold( $thing['key'], GuardNgin_UI::who( $group, $say['text'], $say['means'], '', self::can( $thing, $fixes ) ), '<div class="gn-in">' . $body . '</div>', $open );
	}

	/**
	 * lane 155. Who can solve this thing? Nothing is said when a button here does it, or begins it.
	 *
	 * @param array $thing Thing.
	 * @param array $fixes Its fixes.
	 * @return string See CAN. Empty = a click here.
	 */
	private static function can( $thing, $fixes ) {
		$first = current( self::steps( $thing ) );
		if ( $fixes || ( isset( $first['do'] ) && in_array( $first['do'], array( 'all', 'check', 'formtest' ), true ) ) ) {
			return '';
		}
		$where = array();
		foreach ( $thing['parts'] as $i ) {
			$where[ isset( $i['where'], self::CAN[ $i['where'] ] ) ? $i['where'] : '' ] = true;
		}
		return 1 === count( $where ) && key( $where ) ? self::CAN[ key( $where ) ] : '';
	}

	/**
	 * What is under a step: its button.
	 *
	 * @param array $step  Step.
	 * @param array $thing Thing.
	 * @param array $fixes Its fixes.
	 * @param array $used  Kinds of buttons that are on the page already.
	 * @return string HTML, escaped.
	 */
	private static function under( $step, $thing, $fixes, &$used ) {
		$do   = isset( $step['do'] ) ? $step['do'] : '';
		$html = '';
		if ( 'all' === $do ) {
			$html = self::button( 'all', self::CHECK, array(), 'gn-main', $thing['words']['text'] );
		} elseif ( 'check' === $do ) {
			foreach ( array_unique( array_column( $thing['parts'], 'module' ) ) as $module ) {
				$html .= self::button( 'check', 'Check again', array( 'module' => $module ), '', GuardNgin_Words::area( $module ) . ', ' . $thing['words']['text'] );
			}
		} elseif ( 'fix' === $do ) {
			foreach ( $fixes as $fix => $i ) {
				$html .= self::fix_button( $fix, $i, 'gn-main' );
			}
		} elseif ( 'formtest' === $do || 'ignore' === $do ) {
			foreach ( $thing['parts'] as $i ) {
				$html .= 'ignore' === $do ? self::ignore( $i ) : self::test( $i );
			}
		} elseif ( 'know' === $do ) {
			$html = self::people();
		}
		if ( $html ) {
			$used[ $do ] = true;
		}
		return $html ? '<div class="gn-btns">' . $html . '</div>' : '';
	}

	/**
	 * The details of a thing: what the checks say themselves. They are open to see when they are short.
	 *
	 * @param array $thing Thing.
	 * @param array $used  Kinds of buttons that are somewhere else.
	 * @return string HTML, escaped.
	 */
	private static function details( $thing, $used ) {
		$html = self::parts( $thing, $used );
		$size = 0;
		foreach ( $thing['parts'] as $i ) {
			$size += empty( $i['rule'] ) ? GuardNgin_Facts::size( ...self::facts( $i, '', $thing['words']['means'], self::is_notice( $thing ) ) ) : self::SHORT + 1;
		}
		if ( '' === $html || ( $size <= self::SHORT && count( $thing['parts'] ) < 4 ) ) {
			return $html;
		}
		return '<details class="gn-more" data-key="' . esc_attr( $thing['key'] ) . '-more"><summary>Details' . self::about( $thing['words']['text'] ) . GuardNgin_UI::arrow() . '</summary><div>' . $html . '</div></details>';
	}

	/**
	 * What the checks say themselves about a thing. Its fixes are buttons somewhere else.
	 *
	 * @param array $thing Thing.
	 * @param array $used  Kinds of buttons that are somewhere else.
	 * @return string HTML, escaped.
	 */
	private static function parts( $thing, $used ) {
		$html = '';
		$one   = 1 === count( $thing['parts'] );
		$used += array( 'fix' => true ) + ( $one ? array( 'seen' => true ) : array() ); // In its row already.
		foreach ( $thing['parts'] as $i ) {
			$html .= self::part( $i, $used, $one ? $thing['words']['text'] : '', $thing['words']['means'], self::is_notice( $thing ) );
		}
		return $html;
	}

	/**
	 * Is this thing in a group where nobody has to do anything: "Recommendation" or "Notice"?
	 *
	 * @param array $thing Thing.
	 * @return bool
	 */
	private static function is_notice( $thing ) {
		return ! $thing['now'] && 'you' !== $thing['who'];
	}

	/**
	 * The same for one point in the panel of its area. Also for one that says only how something is and that our team looks after.
	 *
	 * @param array $i Item, with its module.
	 * @return bool
	 */
	private static function is_quiet( $i ) {
		if ( 'tip' === $i['status'] || self::is_urgent( $i ) ) {
			return false;
		}
		return GuardNgin_Runner::is_gap( $i ) ? 'hacked' !== $i['module'] : in_array( GuardNgin_Tools::who( $i ), array( 'team', 'client' ), true );
	}

	/**
	 * What a check has found, as facts with their names and as sentences.
	 *
	 * @param array  $i     Item.
	 * @param string $plain The plain words of the same point, when they stand above. Empty = the title of the check stands there.
	 * @param string $means What it means, when that stands above: nothing is said twice.
	 * @param bool   $quiet The reader has nothing to do about it: then nothing here says what somebody has to do.
	 * @return array Lists for GuardNgin_Facts::html().
	 */
	private static function facts( $i, $plain, $means, $quiet = false ) {
		$title = GuardNgin_Words::plain( $i['title'] );
		$say   = GuardNgin_Facts::split( $title, GuardNgin_Words::plain( $i['detail'] ) );
		$why   = (array) GuardNgin_Settings::get( 'reasons' );
		$needs = array( 'hosting' => 'Access to the hosting', 'dns' => 'Access to the domain' );
		if ( isset( $i['soon'] ) ) { // lane 157: a hole that GuardNgin closes by itself says only when. Its number stays in the report.
			$say['facts'] = array_filter( $say['facts'], static function ( $fact ) {
				return 'Number of the hole' !== $fact[0];
			} );
		}
		if ( in_array( $i['id'], self::OPEN, true ) && $say['facts'] ) {
			$say['facts'][0] = array( 'Found', $say['facts'][0][1], true, true );
		} elseif ( '' !== $plain && $plain !== $title && ! GuardNgin_Goes::is_list( $i['id'] ) ) {
			array_unshift( $say['facts'], array( 'Found', array( $title ), false ) );
		}
		if ( ! $quiet && isset( $i['where'], $needs[ $i['where'] ] ) ) {
			$say['facts'][] = array( 'Needs', array( $needs[ $i['where'] ] ), false );
		}
		if ( isset( $why[ $i['id'] ] ) && in_array( $i['id'], GuardNgin_Results::ignored(), true ) ) {
			$say['facts'][] = array( 'Why ignored', array( $why[ $i['id'] ] ), false );
		}
		return array(
			$say['facts'],
			array_filter( $quiet ? GuardNgin_Facts::calm( $say['more'] ) : $say['more'], static function ( $text ) use ( $means ) {
				return '' === $means || false === strpos( $means, $text );
			} ),
		);
	}

	/**
	 * One point as its check says it, with its buttons.
	 *
	 * @param array  $i     Item, with its module.
	 * @param array  $used  Kinds of buttons that are somewhere else already.
	 * @param string $plain The plain words of this point, when they stand above it.
	 * @param string $means What it means, when that stands above it.
	 * @param bool   $quiet See facts().
	 * @return string HTML, escaped.
	 */
	private static function part( $i, $used = array(), $plain = '', $means = '', $quiet = false ) {
		$skip  = in_array( $i['id'], GuardNgin_Results::ignored(), true );
		$html  = '' === $plain ? '<p><b>' . esc_html( GuardNgin_Words::plain( $i['title'] ) ) . '</b></p>' : '';
		$html .= GuardNgin_Facts::html( ...self::facts( $i, $plain, $means, $quiet ) );
		$html .= GuardNgin_Works::point( $i['id'] ); // lane clean-progress
		$html .= 'ok' !== $i['status'] && GuardNgin_Settings::came_back( $i['id'] ) ? '<p>This point was ignored on this website. It is back, because nobody can ignore it any more: a hacker could hide that way.</p>' : '';
		$back  = 'ok' !== $i['status'] && ! $skip ? GuardNgin_Ignored::why( $i['id'] ) : ''; // lane connect
		$html .= $back ? '<p>' . esc_html( $back ) . '</p>' : '';
		$html .= empty( $i['stop'] ) || $skip ? '' : '<p><a href="' . esc_url( self::url( 'overview', $i['stop'] ) ) . '">Open that sign</a></p>'; // lane 155
		$html .= GuardNgin_Found_Image::show( $i ); // lane lost
		$html .= GuardNgin_Edit_Links::html( $i ); // lane less-notices
		$html .= empty( $i['contact'] ) ? '' : self::contact(); // lane maintenance
		$html .= empty( $i['rule'] ) ? '' : '<p>The rule for .htaccess:</p><pre tabindex="0">' . esc_html( $i['rule'] ) . '</pre>';
		$seen  = isset( $used['seen'] ) ? '' : self::seen( $i );
		$html .= $seen ? '<p>' . esc_html( $seen ) . '</p>' : '';
		$auto  = ! $skip && self::by_itself( $i );
		$bad   = $auto ? GuardNgin_Fixes::failed( $i['fix'] ) : null;
		if ( $bad ) {
			$html .= '<p>' . esc_html( 'GuardNgin tried this by itself on ' . wp_date( 'j F Y', $bad['time'] ) . '. It did not work: ' . GuardNgin_Words::days( $bad['message'] ) . ' It tries again in the next round.' ) . '</p>';
		} elseif ( $auto && ! empty( $i['held'] ) ) {
			$html .= '<p>No button needed.</p>'; // lane 155: its details say already why it waits, and that it comes by itself.
		} elseif ( $auto && GuardNgin_Fixes::question( $i['fix'] ) ) {
			$html .= '<p>GuardNgin does this by itself in the next night. To have it now, press the button.</p>';
		} elseif ( $auto ) {
			$html .= '<p>No button needed: GuardNgin does this by itself after the next check. To have it now, press "Check this area".</p>';
		}
		$buttons = $skip || isset( $used['formtest'] ) ? '' : self::test( $i );
		if ( ! $skip && ! empty( $i['every'] ) && ! empty( $i['form'] ) ) {
			// The first click for the forms of Divi, see GuardNgin_Check_Forms::waits(). After it the switch is in this place.
			$buttons .= self::button( 'formtest', 'Test this form now, and every month by itself', array( 'form' => (int) $i['form'], 'every' => 1 ), '', $i['title'] );
		}
		if ( ! $skip && ! empty( $i['auto'] ) ) {
			$buttons .= '<label class="gn-switch"><input type="checkbox" data-do="formauto" data-form="' . (int) $i['form'] . '" data-to="' . ( 'on' === $i['auto'] ? 'off' : 'on' ) . '"' . ( 'on' === $i['auto'] ? ' checked' : '' ) . '> Test this form automatically' . self::about( $i['title'] ) . '</label>';
		}
		foreach ( $skip || isset( $used['fix'] ) ? array() : self::fixes( array( $i ) ) as $fix => $x ) {
			$buttons .= self::fix_button( $fix, $x );
		}
		$todo = ! $skip && in_array( $i['status'], array( 'fix', 'ask', 'tip' ), true );
		if ( 'security-admins' === $i['id'] && $todo && ! isset( $used['know'] ) ) {
			$buttons .= self::people();
		}
		if ( 'hacked-changed' === $i['id'] && $todo ) {
			$buttons .= self::changed( $i );
		}
		$buttons .= $skip || isset( $used['meant'] ) ? '' : self::meant( $i ); // Lane clean.
		$buttons .= $skip || isset( $used['update'] ) ? '' : self::updates( $i ); // lane 157
		$buttons .= isset( $used['repaired'] ) ? '' : self::repaired( $i );
		$buttons .= isset( $used['law'] ) || $skip ? '' : self::law( $i ); // lane law.
		// lane backup: for a server that does not say how much space there is.
		$buttons .= empty( $i['space'] ) || $skip ? '' : self::button( 'space', 'Enter the space', array( 'module' => $i['module'], 'ask' => 'How much space does this hosting account have?', 'text' => 'It stands in cPanel on the right, under "Disk Usage".', 'why' => 'Write it as it is there, for example: 3.85 GB / 10 GB', 'yes' => 'Save' ), '', $i['title'] );
		$buttons .= isset( $used['ignore'] ) ? '' : self::ignore( $i, $skip );
		$html    .= $buttons ? '<div class="gn-btns">' . $buttons . '</div>' : '';
		return $html ? '<div class="gn-item" data-module="' . esc_attr( $i['module'] ) . '">' . $html . '</div>' : '';
	}

	/**
	 * Buttons for updates, see GuardNgin_Update_Points. // lane 157
	 *
	 * @param array  $i     Item.
	 * @param string $class Class.
	 * @return string HTML, escaped.
	 */
	private static function updates( $i, $class = '' ) {
		$html = '';
		foreach ( isset( $i['update'] ) && is_array( $i['update'] ) ? $i['update'] : array() as $b ) {
			// The keyboard begins at Cancel: an update is never the answer of somebody who only presses Enter.
			$html .= self::button( 'update', $b['text'], array( 'item' => $b['item'], 'confirm' => $b['confirm'], 'care' => 1, 'module' => 'updates' ), $class, isset( $b['about'] ) ? $b['about'] : '' );
		}
		return $html;
	}

	/**
	 * lane maintenance: the two numbers on the page for updates. Grey in the field is what GuardNgin found on the home page.
	 *
	 * @return string HTML, escaped.
	 */
	private static function contact() {
		$of   = GuardNgin_Maintenance::filled();
		$now  = GuardNgin_Maintenance::links();
		$html = '';
		foreach ( array( 'phone' => array( 'Primary phone number', 'Call' ), 'whatsapp' => array( 'WhatsApp number', 'WhatsApp' ) ) as $key => $x ) {
			$found = ! $of[ $key ] && isset( $now[ $x[1] ] ) ? GuardNgin_Maintenance::shown( $now[ $x[1] ] ) : '';
			$html .= '<label><span>' . esc_html( $x[0] ) . '</span><input type="tel" name="' . $key . '" autocomplete="off" value="' . esc_attr( $of[ $key ] ? GuardNgin_Maintenance::shown( $of[ $key ] ) : '' ) . '" placeholder="' . esc_attr( $found ) . '"></label>';
		}
		return '<div class="gn-contact"><p>Visitors can reach you with these numbers during an update. An empty field takes the number from your home page.</p>' . $html . self::button( 'contact', 'Save' ) . '</div>';
	}

	/**
	 * Button for a form test.
	 *
	 * @param array $i Item.
	 * @return string HTML, escaped.
	 */
	private static function test( $i ) {
		return empty( $i['form'] ) ? '' : self::button( 'formtest', 'Send test', array( 'form' => (int) $i['form'] ), '', $i['title'] );
	}

	/**
	 * Lane clean: button for old enquiries that somebody deleted in Form Vault, or that do not stay there. The page asks for the reason.
	 *
	 * @param array $i Item.
	 * @return string HTML, escaped.
	 */
	private static function meant( $i ) {
		return empty( $i['meant'] ) || 'ask' !== $i['status'] ? '' : self::button( 'meant', $i['meant']['label'], array( 'key' => $i['meant']['slug'], 'item' => $i['meant']['mark'], 'module' => $i['module'] ) + self::reason( $i['meant']['ask'] ), 'gn-main', $i['title'] );
	}

	/**
	 * A question with a place to write why: first the question itself, then what it is about, and behind an empty line what to write.
	 *
	 * @param string $text Text.
	 * @return array See GuardNgin_Words::ask().
	 */
	private static function reason( $text ) {
		$part = explode( "\n\n", $text, 2 );
		$cut  = (int) strpos( $part[0], '?' ) + 1;
		return array( 'ask' => 1 < $cut ? substr( $part[0], 0, $cut ) : 'Why is this all right?', 'text' => trim( substr( $part[0], 1 < $cut ? $cut : 0 ) ), 'why' => isset( $part[1] ) ? $part[1] : 'The next person sees your reason.', 'yes' => 'Save' );
	}

	/**
	 * Button "It is repaired", for a sign of a break-in that no check has looked at since. Also when it is ignored.
	 *
	 * @param array $i Item.
	 * @return string HTML, escaped.
	 */
	private static function repaired( $i ) {
		return GuardNgin_Results::is_kept( $i ) ? self::button( 'repaired', 'It is repaired', array( 'item' => GuardNgin_Fixes::mark( $i ), 'key' => $i['id'], 'module' => $i['module'], 'ask' => 'Did somebody look at this?', 'text' => 'Say yes only when it is really repaired.', 'yes' => 'Yes, it is repaired', 'care' => 1 ), '', GuardNgin_Words::plain( $i['title'] ) ) : '';
	}

	/**
	 * Button "Ignore". Not for an administrator that nobody knows and for changes from outside WordPress: these have a button of
	 * their own.
	 *
	 * @param array  $i     Item.
	 * @param bool   $skip  Is it ignored now?
	 * @param string $class Class.
	 * @return string HTML, escaped.
	 */
	private static function ignore( $i, $skip = false, $class = '' ) {
		if ( 'law' === $i['module'] && isset( $i['sum'] ) && ! $skip ) {
			return ''; // lane law: "Looked at, all right" stands in its place. join 160: in every list.
		}
		if ( ( ! in_array( $i['status'], array( 'fix', 'ask', 'tip' ), true ) && ! GuardNgin_Runner::is_stuck( $i ) ) || in_array( $i['id'], GuardNgin_Settings::FIRM, true ) || ( ! $skip && 'ask' === $i['status'] && GuardNgin_Goes::is_list( $i['id'] ) ) ) { // lane 156: is_list
			return '';
		}
		$ask = $skip ? array() : array( 'ask' => 'Ignore this?', 'text' => 'It goes out of your list. When something about it changes, GuardNgin shows it again.', 'yes' => 'Ignore' );
		return self::button( 'ignore', $skip ? 'Look at this again' : 'Ignore', array( 'item' => $i['id'], 'module' => $i['module'], 'key' => GuardNgin_Ignored::shown( $i ), 'to' => $skip ? 'look' : 'ignore' ) + $ask, $class, GuardNgin_Words::plain( $i['title'] ) );
	}

	/**
	 * The same for a thing that is one point: then it stands beside the button that matters. More points have it each at its own.
	 *
	 * @param array  $thing Thing.
	 * @param array  $used  Kinds of buttons that are on the page already.
	 * @param string $class Class.
	 * @return string HTML, escaped.
	 */
	private static function skip( $thing, &$used, $class = '' ) {
		if ( 1 !== count( $thing['parts'] ) || isset( $used['ignore'] ) ) {
			return '';
		}
		$used['ignore'] = true;
		return self::ignore( reset( $thing['parts'] ), false, $class );
	}

	/**
	 * Lane law: what a person can answer about a point of the law check. "All right" ends when the page changes, so there is no "Ignore".
	 *
	 * @param array $i Item.
	 * @return string HTML, escaped.
	 */
	private static function law( $i ) {
		if ( 'law' !== $i['module'] ) {
			return ''; // Points of the break-in check have a "sum" too: what somebody has ignored (GuardNgin_Ignored).
		}
		$about = GuardNgin_Words::plain( $i['title'] );
		if ( isset( $i['answer'] ) && 'country' === $i['answer'] ) {
			return self::button( 'law', GuardNgin_Law::name( 'MY' ), array( 'to' => 'country', 'item' => 'MY', 'module' => $i['module'] ), '', $about ) . self::button( 'law', 'Another country', array( 'to' => 'country', 'item' => GuardNgin_Law::OTHER, 'module' => $i['module'] ), '', $about );
		}
		if ( ! empty( $i['doors'] ) ) {
			return self::button( 'law', 'Look at it anyway', array( 'to' => 'ok', 'item' => $i['id'], 'key' => md5( implode( ',', $i['doors'] ) ), 'module' => $i['module'] ), '', $about );
		}
		if ( empty( $i['sum'] ) && empty( $i['looked'] ) ) {
			return '';
		}
		return isset( $i['looked'] )
			? self::button( 'law', 'Look at this again', array( 'to' => 'again', 'item' => $i['id'], 'module' => $i['module'] ), 'gn-plain', $about )
			: self::button( 'law', 'Looked at, all right', array( 'to' => 'ok', 'item' => $i['id'], 'key' => $i['sum'], 'module' => $i['module'], 'ask' => 'Why is this all right?', 'text' => 'Write it for the next person. No names of people: this text is kept.', 'why' => 'The next person sees your reason.', 'yes' => 'Save' ), '', $about );
	}

	/**
	 * Buttons for administrators that no person has confirmed.
	 *
	 * @return string HTML, escaped.
	 */
	private static function people() {
		$old  = GuardNgin_Fixes::waiting();
		$html = '';
		$one  = static function ( $login ) {
			return self::button( 'know', 'I know this person: ' . $login, array( 'item' => $login, 'ask' => 'Do you know who uses the account ' . $login . '?', 'text' => 'Say yes only when this person must be an administrator.', 'yes' => 'Yes, I do' ) );
		};
		foreach ( array_diff( GuardNgin_Fixes::strangers(), 1 < count( $old ) ? $old : array() ) as $login ) {
			$html .= $one( $login );
		}
		if ( 1 < count( $old ) ) {
			$names = implode( ', ', $old );
			$html .= self::button( 'knowall', 'I know all of these: ' . $names, array( 'item' => wp_json_encode( $old ), 'ask' => 'Do you know who uses each of these accounts?', 'text' => $names . '. Say yes only when all of them must be administrators.', 'yes' => 'Yes, I do' ) );
			$html .= '<details class="gn-more" data-key="people"><summary>Or one at a time' . GuardNgin_UI::arrow() . '</summary><div class="gn-btns">' . implode( '', array_map( $one, $old ) ) . '</div></details>';
		}
		return $html;
	}

	/**
	 * Buttons for changes that nobody made in WordPress.
	 *
	 * @param array $i Item.
	 * @return string HTML, escaped.
	 */
	private static function changed( $i ) {
		$html = '';
		if ( GuardNgin_Watch::closable() ) {
			$html .= self::button( 'known', 'It is all right', array( 'item' => GuardNgin_Fixes::seen( $i ), 'ask' => 'Do you know who made each of these changes?', 'text' => 'Say yes only when all of them are right. This does not confirm administrators.', 'yes' => 'Yes, all are right', 'care' => 1 ) );
		}
		$names = implode( ', ', GuardNgin_Fixes::droppable() );
		if ( '' !== $names ) {
			$html .= self::button( 'dropnames', 'Take out of the list: ' . $names, array( 'ask' => 'Take these names out of the list?', 'text' => $names . '. They have no administrator account any more.', 'yes' => 'Take them out', 'care' => 1 ) );
		}
		return $html;
	}

	/**
	 * lane 155. Does everything here wait, because the website breaks off by itself?
	 *
	 * @param array $items What GuardNgin does by itself.
	 * @return bool
	 */
	private static function all_wait( $items ) {
		return $items && count( wp_list_filter( $items, array( 'held' => true ) ) ) === count( $items );
	}

	/**
	 * Known holes that GuardNgin closes by itself. They are still open, so the first page says it. // lane 157
	 *
	 * @param array $results Results.
	 * @return array Title and second line. Empty = there are none.
	 */
	private static function closes( $results ) {
		$all = array();
		foreach ( isset( $results['updates']['items'] ) ? $results['updates']['items'] : array() as $i ) {
			isset( $i['soon'] ) && $all[] = (int) $i['soon'];
		}
		if ( ! $all ) {
			return array();
		}
		GuardNgin_Way_Home::load();
		$n    = count( $all );
		$last = GuardNgin_Update_Points::night( max( $all ) );
		$wait = count( array_keys( $all, 0, true ) );
		$when = $wait ? '' : ( 1 === $n || 'tonight' === $last ? ' ' : ', the last one ' ) . $last;
		return array( 'GuardNgin closes ' . self::n( $n, 'known security hole', 'known security holes' ) . ' by itself' . $when, $wait ? ( $wait < $n ? 'Some of them wait' : ( 1 === $n ? 'It waits' : 'They wait' ) ) . ' at this moment, and the area "Updates" says why.' : '' );
	}

	/**
	 * What GuardNgin does by itself, in one row.
	 *
	 * @param array $items Items.
	 * @return string HTML, escaped.
	 */
	private static function own( $items ) {
		$texts = array();
		$html  = '';
		foreach ( $items as $i ) {
			$texts[] = GuardNgin_Words::look( $i['id'], $i['title'], $i['detail'] )['text'];
			$html   .= '<li><p class="gn-strong">' . esc_html( end( $texts ) ) . '</p>' . str_replace( 'press "Check this area"', 'press "' . self::CHECK . '"', self::part( $i, array(), end( $texts ) ) ) . '</li>';
		}
		$waits = self::all_wait( $items ); // lane 155
		return $items ? GuardNgin_UI::fold( 'own', GuardNgin_UI::who( $waits ? 'checks' : 'fine', $waits ? 'GuardNgin waits' : 'GuardNgin is on it', implode( '. ', array_unique( $texts ) ) . '.' ), '<div class="gn-in"><ul class="gn-lines">' . $html . '</ul></div>' ) : '';
	}

	/**
	 * Is this a notice that cannot wait for long?
	 *
	 * @param array $thing Thing.
	 * @return bool
	 */
	private static function is_first( $thing ) {
		return (bool) preg_grep( '~^(security-ssl|updates-core|updates-closed-.+|files-core-missing|house-files-open)$~D', array_column( $thing['parts'], 'id' ) );
	}

	/**
	 * The drawing for a row that is about one area. For more of them it is a list.
	 *
	 * @param array $things Things.
	 * @return string Name for GuardNgin_UI::ic().
	 */
	private static function drawing( $things ) {
		$areas = array_unique( array_column( array_merge( array(), ...array_column( $things, 'parts' ) ), 'module' ) );
		return 1 === count( $areas ) ? reset( $areas ) : 'all';
	}

	/**
	 * What only the client can say: every idea, and the points that only the owner of the website can answer. Not counted, and not work
	 * that is open.
	 *
	 * @param array $things Things of the group "idea".
	 * @return string HTML, escaped.
	 */
	private static function ideas( $things ) {
		$rows = array();
		foreach ( $things as $thing ) {
			$i      = $thing['parts'][0];
			$rows[] = self::fold( $thing, 'idea', 'tip' === $i['status'] ? self::idea( $i ) : self::quiet( $thing ) );
		}
		return $rows ? '<div class="gn-card gn-list gn-ideas">' . GuardNgin_UI::rows( $rows, 'ideas-more', 12 ) . '</div>' : self::nothing( 'Nothing to recommend at the moment.' );
	}

	/**
	 * What is under the title of an idea: why it is one, how to do it, and the buttons. It would change how the website looks or what it says,
	 * so there is a button only when Undo is one click.
	 *
	 * @param array $i Item.
	 * @return string HTML, escaped.
	 */
	private static function idea( $i ) {
		return ( empty( $i['say'] ) ? '' : '<p>' . esc_html( $i['say'] ) . '</p>' ) . '<p>' . esc_html( GuardNgin_Words::plain( $i['detail'] ) ) . '</p>' . GuardNgin_Edit_Links::html( $i ) . '<div class="gn-btns">' . ( $i['fix'] ? self::fix_button( $i['fix'], $i ) : '' ) . self::ignore( $i ) . '</div>';
	}

	/**
	 * A row of these two groups.
	 *
	 * @param array  $thing Thing.
	 * @param string $group idea or note.
	 * @param string $html  What is under it, escaped.
	 * @return string HTML, escaped.
	 */
	private static function fold( $thing, $group, $html ) {
		return GuardNgin_UI::fold( $group . '-' . $thing['key'], GuardNgin_UI::who( self::drawing( array( $thing ) ), $thing['words']['text'] ), '<div class="gn-in">' . $html . '</div>' );
	}

	/**
	 * What is under a point that asks nobody here for anything: what it means, its details, and "Ignore".
	 *
	 * @param array $thing Thing.
	 * @return string HTML, escaped.
	 */
	private static function quiet( $thing ) {
		$used = array();
		$skip = self::skip( $thing, $used );
		$say  = implode( ' ', GuardNgin_Facts::calm( GuardNgin_Facts::sentences( $thing['words']['means'] ) ) );
		// lane 156: nothing is to do, but what goes by itself can be kept. join 160: one with two answers has both of them here, not only the second.
		$keep = '';
		foreach ( $thing['parts'] as $i ) {
			foreach ( empty( $i['fixes'] ) ? array() : array_keys( self::fixes( array( $i ) ) ) as $fix ) {
				$keep .= self::fix_button( $fix, $i );
			}
		}
		return ( '' === $say ? '' : '<p>' . esc_html( $say ) . '</p>' ) . ( empty( $thing['whole'] ) ? self::details( $thing, $used ) : self::parts( $thing, $used ) ) . ( $keep . $skip ? '<div class="gn-btns">' . $keep . $skip . '</div>' : '' );
	}

	/**
	 * What is good to know and nothing to do here: the points that our team solves, and what GuardNgin does by itself. Calm, and not
	 * counted. Whose work a point is, and what has to be done, stands nowhere: our team reads that in the report.
	 *
	 * @param array $notes Things of the group "note".
	 * @param array $own   Points that GuardNgin does by itself.
	 * @param array $holes From closes(). // lane 157
	 * @return string HTML, escaped.
	 */
	private static function notices( $notes, $own, $holes ) {
		$rows = $holes ? array( '<a class="gn-row" href="#area-updates">' . GuardNgin_UI::who( 'updates', $holes[0], $holes[1] ) . GuardNgin_UI::arrow() . '</a>' ) : array();
		foreach ( $notes as $thing ) {
			$rows[] = self::fold( $thing, 'note', self::quiet( $thing ) );
		}
		// What is good news goes away after a check that stopped early: the class "gn-well", see doubt() in admin.js.
		$good = self::own( $own );
		$html = GuardNgin_UI::rows( $rows, 'notes-more', 6 ) . ( $good ? '<div class="gn-well">' . $good . '</div>' : '' );
		return $html ? '<section class="gn-part gn-notice' . ( $rows ? '' : ' gn-well' ) . '"><div class="gn-part-head"><h2>Notice</h2></div><div class="gn-card gn-list">' . $html . '</div></section>' : '';
	}

	/**
	 * Points with something to do that somebody has ignored.
	 *
	 * @param array $results Results.
	 * @return array Items with their module.
	 */
	private static function skipped( $results ) {
		$out = array();
		foreach ( $results as $module => $r ) {
			foreach ( $r['items'] as $i ) {
				if ( ( in_array( $i['status'], array( 'fix', 'ask' ), true ) || GuardNgin_Runner::is_stuck( $i ) ) && in_array( $i['id'], GuardNgin_Results::ignored(), true ) ) {
					$out[] = array_merge( $i, array( 'module' => $module ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Why a part is not fine. Nothing of it = it is fine. What GuardNgin solves by itself is fine, and so is what nobody can check
	 * here: the row says that openly. In doubt a part is not fine.
	 *
	 * @param string $id      Module.
	 * @param array  $results Results.
	 * @return array none: it was never checked. items: something to do, also when it is ignored. gaps: points that a check could not
	 *               look at. old: days without a check. stopped: the last round did not finish it. signs: for "Break-in check", other
	 *               parts with a sign of a break-in.
	 */
	private static function against( $id, $results ) {
		if ( ! isset( $results[ $id ] ) ) {
			return array( 'none' => true );
		}
		$items = array();
		$signs = array();
		foreach ( array_merge( array_values( GuardNgin_Runner::problems( $results ) ), self::skipped( $results ) ) as $i ) {
			$own = self::by_itself( $i ) && ! GuardNgin_Fixes::failed( $i['fix'] ) && ! in_array( $i['id'], GuardNgin_Results::ignored(), true );
			if ( $i['module'] === $id ? ! $own : 'hacked' === $id && GuardNgin_Results::is_sign( $i ) ) {
				$items[] = $i;
				if ( $i['module'] !== $id ) {
					$signs[] = $i['module'];
				}
			}
		}
		$mine = array( $id => $results[ $id ] );
		return array_filter(
			array(
				'items'   => $items,
				'gaps'    => array_merge( self::gaps( $mine, false ), self::gaps( $mine, true ) ),
				'old'     => self::old( $results[ $id ] ),
				'stopped' => in_array( $id, self::stopped( $results ), true ),
				'signs'   => $signs,
			)
		);
	}

	/**
	 * Lane law: is this a part where nothing at all was looked at, such as the law of a country that GuardNgin does not know? That is no
	 * work, and it is not fine either. The check says it with "whole".
	 *
	 * @param array $r Result of a module.
	 * @return bool
	 */
	private static function unseen( $r ) {
		return array() !== array_filter( array_column( $r['items'], 'whole' ) );
	}

	/**
	 * Points that nobody can check on this website.
	 *
	 * @param array $results Results.
	 * @return array Items.
	 */
	private static function never( $results ) {
		return array_filter( array_merge( array(), ...array_values( array_column( $results, 'items' ) ) ), static function ( $i ) {
			return isset( $i['unknown'] ) && 'never' === $i['unknown'] && 'info' === $i['status'] && ! in_array( $i['id'], GuardNgin_Results::ignored(), true );
		} );
	}

	/**
	 * The same as sentences. That is no work and no danger, but nobody may think that it was checked.
	 *
	 * @param array $results Results.
	 * @return string
	 */
	private static function blind( $results ) {
		$say = array();
		foreach ( self::never( $results ) as $i ) {
			$say[] = rtrim( GuardNgin_Words::look( $i['id'], $i['title'], $i['detail'] )['text'], '. ' ) . '.';
		}
		$say  = array_values( array_unique( $say ) );
		$more = count( $say ) > 3 ? count( $say ) - 2 : 0;
		return implode( ' ', $more ? array_slice( $say, 0, 2 ) : $say ) . ( $more ? ' ' . $more . ' more points cannot be checked here.' : '' );
	}

	/**
	 * What an area is, in one word with its sign. "Good" stands alone only when every point of it was looked at and is fine.
	 *
	 * @param string $id      Module.
	 * @param array  $results Results.
	 * @param array  $things  Its things, from things().
	 * @return array Kind for GuardNgin_UI::state(), and the word.
	 */
	private static function state( $id, $results, $things ) {
		$why = self::against( $id, $results );
		if ( isset( $why['none'] ) ) {
			return array( 'open', 'Not checked yet' );
		}
		$mine = array( $id => $results[ $id ] );
		$skip = self::skipped( $mine );
		$left = count( $skip ) . ' ignored';
		$loud = array_filter( $skip, static function ( $i ) {
			return GuardNgin_Results::is_sign( $i ) || ( ! GuardNgin_Runner::is_gap( $i ) && self::is_urgent( $i ) );
		} );
		if ( $things['now'] || $loud || isset( $why['signs'] ) ) {
			return array( 'now', GuardNgin_UI::STATES['now'] . ( $things['now'] || ! $loud ? '' : ', ' . $left ) );
		}
		if ( $things['wait'] ) {
			return array( 'todo', GuardNgin_UI::STATES['wait'] );
		}
		if ( isset( $why['old'] ) ) {
			return array( 'open', $why['old'] < 0 ? 'Not checked' : 'Not checked for ' . $why['old'] . ' days' );
		}
		if ( isset( $why['stopped'] ) ) {
			return array( 'open', 'Not finished' );
		}
		$dark = self::dark( $mine );
		if ( $dark || isset( $why['gaps'] ) ) {
			return array( 'open', GuardNgin_Runner::blind( $dark ) ? 'Not finished' : 'Partly checked' );
		}
		if ( $things['idea'] ) {
			return array( 'idea', 'Recommendation' );
		}
		if ( $things['note'] ) {
			return array( 'note', 'Notice' );
		}
		if ( in_array( $id, GuardNgin_Runner::missing( $results ), true ) ) {
			return array( 'open', 'Was good' ); // By the version before the update.
		}
		if ( $skip ) {
			return array_filter( $skip, array( __CLASS__, 'is_dark' ) ) ? array( 'open', ucfirst( $left ) ) : array( 'good', 'Good, ' . $left );
		}
		if ( $things['own'] || self::closes( $mine ) /* lane 157 */ || array_column( $results[ $id ]['items'], 'at_work' ) /* join 160: a plugin that comes back, or one that is changed */ ) {
			// lane round-dies: nor when a change stands still, or when the round does.
			$work  = array_filter( $results[ $id ]['items'], static function ( $i ) {
				return ! empty( $i['at_work'] );
			} );
			$still = $work ? count( array_filter( $work, array( 'GuardNgin_Stops', 'is_still' ) ) ) === count( $work ) : '' !== GuardNgin_Stops::rests();
			return ( $things['own'] ? self::all_wait( $things['own'] ) : $still ) ? array( 'open', 'GuardNgin waits' ) : array( 'good', 'GuardNgin is on it' ); // lane 155
		}
		if ( self::unseen( $results[ $id ] ) ) {
			return array( 'open', 'Not looked at' ); // lane law.
		}
		// What nobody can check on this website is no work, but it is said.
		$never = count( self::never( $mine ) );
		if ( ! empty( $results[ $id ]['apart'] ) && ! $never ) {
			return array( 'good', 'Checked' ); // lane less-notices: "Good" would not be the whole truth.
		}
		return array( 'good', 'Good' . ( $never ? ', ' . $never . ' not checked' : '' ) );
	}

	/**
	 * All areas of the website: a table, one row for each of them. A row opens the area, see card().
	 *
	 * @param array $results Results.
	 * @param array $things  Things.
	 * @param array $states  lane look156: states of the areas while a check runs, see run().
	 * @return string HTML, escaped.
	 */
	private static function areas( $results, $things, $states = array() ) {
		$above = array();
		foreach ( array_merge( $things['now'], $things['wait'], $things['idea'], $things['note'] ) as $thing ) {
			foreach ( $thing['parts'] as $i ) {
				$above[] = $i['id'];
			}
		}
		$html = '';
		foreach ( array_keys( GuardNgin_Results::modules() ) as $id ) {
			$html .= self::card( $id, $above, isset( $states[ $id ] ) ? $states[ $id ] : '' );
		}
		$old = array_intersect( GuardNgin_Runner::missing( $results ), array_keys( $results ) );
		return '<section class="gn-part"><div class="gn-part-head"><h2>All areas</h2>' . ( $old ? '<p class="gn-note">From before the update of GuardNgin.</p>' : '' ) . '</div><div class="gn-card gn-table">' . $html . '</div></section>';
	}

	/**
	 * The points about the numbers of the pictures as they are at this moment. Only for a run by hand, and for a day after it: then the last
	 * check knows less.
	 *
	 * @param array $all Points of the part, under their id.
	 * @return array
	 */
	private static function counted( $all ) {
		GuardNgin_Runner::load( 'pictures' );
		unset( $all['pictures-webp'], $all['pictures-saved'] );
		foreach ( GuardNgin_Check_Pictures::judge_progress( GuardNgin_Pictures::saved(), GuardNgin_Old_Pictures::state() ) as $i ) {
			$all += array( $i['id'] => $i + array( 'module' => 'pictures' ) );
		}
		return $all;
	}

	/**
	 * What the smaller pictures save for visitors, and how far the work is. Mostly only what the last check says.
	 *
	 * @param array|null $results Results. Null = read them.
	 * @return string HTML, escaped.
	 */
	public static function pictures( $results = null ) {
		$live    = GuardNgin_Pictures_Now::is_on();
		$results = null === $results ? self::results() : $results;
		$all     = isset( $results['pictures'] ) ? array_column( $results['pictures']['items'], null, 'id' ) : array();
		$all  = $live || GuardNgin_Pictures_Now::was_on() ? self::counted( $all ) : $all;
		$webp = isset( $all['pictures-webp'] ) ? $all['pictures-webp'] : array( 'title' => '', 'detail' => '' );
		$n    = preg_match( '~^(\d+) of (\d+) pictures ~', $webp['title'], $m ) ? array( (int) $m[1], (int) $m[2] ) : array();
		// Why it does not go on, or why nobody sees it: a point for a person, which stands above.
		$stop = '';
		$why  = '';
		foreach ( array( 'pictures-space', 'pictures-new', 'pictures-late', 'pictures-timer', 'pictures-rule', 'pictures-cdn' ) as $id ) {
			if ( '' === $stop && isset( $all[ $id ] ) && in_array( $all[ $id ]['status'], array( 'ask', 'fix' ), true ) && ! self::by_itself( $all[ $id ] ) ) {
				$stop = rtrim( GuardNgin_Words::look( $id, $all[ $id ]['title'], $all[ $id ]['detail'] )['text'], '. ' ) . '.';
				$why  = $id;
			}
		}
		$less = isset( $all['pictures-saved'] );
		$halt = $live ? self::button( 'pictures', 'Stop', array( 'to' => 'stop' ) ) : '';
		if ( ! $n && ! $less ) {
			$say = self::no_pictures( $all, $stop );
			if ( $live ) {
				// Nobody can count them at this moment, but the work is on: it can be stopped, and the page asks again.
				return self::pictures_card( '', $say ? $say : array( '', GuardNgin_Pictures_Now::say() ), $halt, true );
			}
			return $say ? self::pictures_card( '', $say ) : self::nothing( 'No numbers yet. They come with the next check.' );
		}
		if ( $n && ! $n[1] ) {
			return self::pictures_card( '', array( 'No images yet.', $stop ? $stop : 'GuardNgin looks at them when there are some.' ) );
		}
		$wait = preg_match( '~(?:^|\. )(\d+) of \d+ (?:images|pictures) waits?\.~', $webp['detail'], $m ) ? (int) $m[1] : 0;
		if ( $live && $n && $wait ) {
			return self::pictures_card( self::numbers( array( ( $n[1] - $wait ) . ' of ' . $n[1], 'images are done' ), 100 * ( $n[1] - $wait ) / $n[1] ), array( '', GuardNgin_Pictures_Now::say() ), $halt, true );
		}
		$big  = $n ? array( $n[0] . ' of ' . $n[1], 'images have a small copy' ) : array();
		$bar  = $n ? 100 * $n[0] / $n[1] : 0;
		if ( $less && preg_match( '~(\d+)%~', $all['pictures-saved']['title'], $part ) && preg_match( '~([\d.]+ [KMG]B) before, ([\d.]+ [KMG]B) now~', $all['pictures-saved']['detail'], $size ) ) {
			// Do browsers get them? When the last test does not say yes, this line does not either.
			$sent = ! isset( $all['pictures-rule'] ) ? ! isset( $all['pictures-cdn'] ) && ! isset( $all['pictures-not-sent'] ) : 'ok' === $all['pictures-rule']['status'];
			$big  = array( $part[1] . '%', 'smaller images' . ( $sent ? ' for visitors' : '' ) );
			$bar  = 100 - (int) $part[1];
			$less = '<p><span><b>' . esc_html( $size[2] ) . '</b> now</span><span>' . esc_html( $size[1] ) . ' before</span></p>';
		} else {
			$less = '';
		}
		if ( ! $big ) {
			return self::nothing( 'No numbers yet. They come with the next check.' );
		}
		$top  = self::numbers( $big, $bar, $less );
		if ( ! $n ) {
			return self::pictures_card( $top, array( '', $stop ) );
		}
		if ( ! $wait ) {
			return self::pictures_card( $top, array( 1 === $n[1] ? 'The image is done.' : 'All ' . $n[1] . ' images are done.', ( $n[0] === $n[1] ? '' : ( $less ? $n[0] . ' have a small copy, the' : 'The' ) . ' others stay as they are. ' ) . $stop ) );
		}
		$say = $less ? array( $n[0] . ' of ' . $n[1] . ' images', 'have a small copy.' ) : array( '', '' );
		$end = $stop ? '' : GuardNgin_Pictures_Now::why();
		if ( $end ) {
			$say[1] .= ' ' . $end;
		} elseif ( $stop ) {
			// Without a rule the copies are there, but the server does not send them.
			$say[1] .= in_array( $why, array( 'pictures-rule', 'pictures-cdn' ), true ) ? ' ' . $stop : ' Stopped: ' . $stop;
		} elseif ( preg_match( '~did not run since (\d{4}-\d\d-\d\d)~', $webp['detail'], $m ) ) {
			$say[1] .= ' Stopped: the job did not run since ' . wp_date( 'j M Y', strtotime( $m[1] . ' 12:00 UTC' ) ) . '.';
		} else {
			$say[1] .= ( $n[0] ? ' Goes on' : ' Starts' ) . ' by itself' . ( false === strpos( $webp['detail'], 'works by day' ) ? ( $n[0] ? ' every night.' : ' at night.' ) : ', a few at a time.' );
		}
		return self::pictures_card( $top, $say, ! $stop && GuardNgin_Pictures_Now::may() ? self::button( 'pictures', $n[0] ? 'Make the rest now' : 'Make them now', array( 'to' => 'start' ) ) : '' );
	}

	/**
	 * The large number of the card, and its bar.
	 *
	 * @param array  $big  Number, and what it is.
	 * @param float  $bar  Percent.
	 * @param string $less What is under the bar. HTML, escaped.
	 * @return string HTML, escaped.
	 */
	private static function numbers( $big, $bar, $less = '' ) {
		return '<div><div class="gn-big"><strong>' . esc_html( $big[0] ) . '</strong><span>' . esc_html( $big[1] ) . '</span></div><div class="gn-much"><span class="gn-bar"><i style="width:' . ( $bar ? max( 1, (int) round( $bar ) ) : 0 ) . '%"></i></span>' . $less . '</div></div>';
	}

	/**
	 * The words when this website has no numbers about its pictures.
	 *
	 * @param array  $all  Points of the part, under their id.
	 * @param string $stop Why it does not go on.
	 * @return array What is strong, and the rest. Empty when nobody knows anything.
	 */
	private static function no_pictures( $all, $stop ) {
		if ( isset( $all['pictures-webp']['unknown'] ) ) {
			return array( 'The images could not be counted.', 'GuardNgin tries again.' );
		}
		if ( $stop ) {
			return array( 'No small copies are made here now.', $stop );
		}
		foreach ( array( 'pictures-new', 'pictures-not-sent', 'pictures-rule' ) as $id ) {
			if ( isset( $all[ $id ] ) && 'info' === $all[ $id ]['status'] ) {
				return array( 'GuardNgin makes no small copies here.', rtrim( GuardNgin_Words::plain( $all[ $id ]['title'] ), '. ' ) . '.' );
			}
		}
		return array();
	}

	/**
	 * The card of the pictures.
	 *
	 * @param string $top    Numbers. HTML, escaped.
	 * @param array  $say    What is strong in the last line, and the rest of it.
	 * @param string $button Button beside it. HTML, escaped.
	 * @param bool   $live   The work goes on now: the page asks for news.
	 * @return string HTML, escaped.
	 */
	private static function pictures_card( $top, $say, $button = '', $live = false ) {
		$line = ( '' === $say[0] ? '' : '<b>' . esc_html( $say[0] ) . '</b> ' ) . esc_html( trim( $say[1] ) );
		return '<div class="gn-card gn-pics"' . ( $live ? ' data-live="1"' : '' ) . '>' . $top . ( '' === $line . $button ? '' : '<div class="gn-go">' . ( '' === $line ? '' : '<p>' . $line . '</p>' ) . $button . '</div>' ) . '</div>';
	}

	/**
	 * What a line in an area is: its sign and its word. The colour or the weight of the letters alone says nothing to many people.
	 *
	 * @param array $i Item.
	 * @return array As state().
	 */
	private static function tag( $i ) {
		if ( in_array( $i['id'], GuardNgin_Results::ignored(), true ) ) {
			return array( '', 'Ignored' );
		}
		if ( isset( $i['unknown'] ) && ( 'info' === $i['status'] || GuardNgin_Runner::is_gap( $i ) ) ) {
			return array( 'open', 'Not checked' );
		}
		if ( ! empty( $i['at_work'] ) ) {
			return GuardNgin_Stops::is_still( $i ) ? array( 'open', 'GuardNgin waits' ) : array( 'good', 'GuardNgin is on it' ); // join 160
		}
		if ( 'tip' === $i['status'] ) {
			return array( 'idea', 'Recommendation' );
		}
		if ( self::by_itself( $i ) && ! GuardNgin_Fixes::failed( $i['fix'] ) ) {
			return empty( $i['held'] ) ? array( 'good', 'GuardNgin is on it' ) : array( 'open', 'GuardNgin waits' ); // lane 155
		}
		if ( in_array( $i['status'], array( 'fix', 'ask' ), true ) ) {
			if ( self::is_urgent( $i ) ) {
				return array( 'now', GuardNgin_UI::GROUPS['now'] );
			}
			$who = GuardNgin_Tools::who( $i );
			if ( 'you' !== $who && self::is_dark( $i ) ) {
				return array( 'open', GuardNgin_Runner::blind( array( $i ) ) ? 'Not finished' : 'Not checked' );
			}
			return 'you' === $who ? array( 'todo', GuardNgin_UI::GROUPS['wait'] ) : ( 'client' === $who ? array( 'idea', 'Recommendation' ) : array( 'note', 'Notice' ) );
		}
		return 'ok' === $i['status'] ? array( 'good', GuardNgin_UI::STATES['fine'] ) : array( '', 'Info' );
	}

	/**
	 * One area: a row with its state, and under it everything that its check says. admin.js shows that in a panel on top of the page.
	 * Without JavaScript the row opens where it is.
	 *
	 * @param string $id    Module.
	 * @param array  $above Points that stand above on the same page already. Without it, the part is alone, and is open when there
	 *                      is something to do.
	 * @param string $state lane look156: its state while a check runs, as HTML.
	 * @return string HTML, escaped.
	 */
	public static function card( $id, $above = null, $state = '' ) {
		$results = self::results();
		$r       = isset( $results[ $id ] ) ? $results[ $id ] : null;
		$things  = self::things( $r ? array( $id => $r ) : array(), false );
		$n       = count( $things['now'] ) + count( $things['wait'] );
		$order   = array_flip( array( 'ask', 'fix', 'info', 'tip', 'ok' ) );
		$lines   = array_fill_keys( array_keys( $order ), '' );
		foreach ( $r ? $r['items'] : array() as $i ) {
			$i    += array( 'module' => $id );
			$skip  = in_array( $i['id'], GuardNgin_Results::ignored(), true );
			if ( 'ok' === $i['status'] && '' === $i['title'] ) {
				continue;
			}
			// What stands above on the page too has the same words here, and then what the check says itself. Its buttons are here too.
			$text                   = in_array( $i['id'], (array) $above, true ) && ! GuardNgin_Runner::is_gap( $i ) ? GuardNgin_Words::look( $i['id'], $i['title'], $i['detail'] )['text'] : '';
			$text                   = GuardNgin_Words::plain( $i['title'] ) === $text ? '' : $text;
			$tag                    = self::tag( $i );
			if ( 'idea' === $tag[0] ) {
				// It has a place of its own, with its message and its buttons.
				$text = '' === $text ? GuardNgin_Words::plain( $i['title'] ) : $text;
				$say  = '<p class="gn-strong">' . esc_html( $text ) . '</p><p><a href="' . esc_url( self::url( 'recommendations', 'idea-' . $i['id'] ) ) . '">Open' . self::about( $text ) . '</a></p>';
			} else {
				$say = ( '' === $text ? '' : '<p class="gn-strong">' . esc_html( $text ) . '</p>' ) . self::part( $i, array(), $text, '', self::is_quiet( $i ) );
			}
			$lines[ $i['status'] ] .= '<li class="gn-line-' . esc_attr( $skip ? 'skip' : $i['status'] ) . '">' . GuardNgin_UI::state( $tag[0], $tag[1] ) . $say . '</li>';
		}
		$fixed = $r ? GuardNgin_Fixes::done_for( $id, $r['time'] ) : array();
		// Why it is not good, or that a part of it was not looked at.
		$why   = self::against( $id, $results );
		$skip  = $r ? count( self::skipped( array( $id => $r ) ) ) : 0;
		$old   = isset( $why['old'] ) ? ( $why['old'] < 0 ? '' : 'not checked for ' . $why['old'] . ' days' ) : ( isset( $why['stopped'] ) ? 'the last check did not finish' : '' );
		$note  = implode( ', ', array_filter( array( $n ? self::count( $n ) : '', $things['idea'] ? self::n( count( $things['idea'] ), 'recommendation', 'recommendations' ) : '', $things['note'] ? self::n( count( $things['note'] ), 'notice', 'notices' ) : '', $things['own'] ? 'GuardNgin is on it' : '', $skip ? $skip . ' ignored' : '', isset( $why['signs'] ) ? 'signs in ' . self::names( $why['signs'] ) : '', $old, isset( $why['gaps'] ) ? count( $why['gaps'] ) . ' not checked' : '' ) ) );
		$note .= $note ? '. ' : '';
		$note .= $r ? ( $r['time'] ? 'Checked ' . self::when( $r['time'] ) . ( isset( $r['seconds'] ) ? ', ' . $r['seconds'] . ' s' : '' ) : 'Nobody knows when this was checked' ) . '.' . ( isset( $r['part'] ) ? ' Important points: ' . self::when( $r['part'] ) . '.' : '' ) : 'Not checked yet.';
		$never = $r ? self::blind( array( $id => $r ) ) : '';
		$body  = '<div class="gn-in" data-module="' . esc_attr( $id ) . '"><p class="gn-about-area">' . esc_html( ucfirst( $note ) . ( $never ? ' ' . $never : '' ) ) . '</p>';
		$body .= $fixed ? '<p class="gn-fixed"><b>Fixed by itself:</b> ' . esc_html( implode( ' ', $fixed ) ) . '</p>' : '';
		$body .= '<ul class="gn-lines">' . implode( '', $lines ) . '</ul><div class="gn-btns gn-end">' . ( 'pictures' === $id ? '<a class="gn-btn" href="' . esc_url( self::url( 'pictures' ) ) . '">See all numbers</a>' : '' ) . self::button( 'check', 'Check this area', array(), '', GuardNgin_Words::area( $id ) ) . '</div></div>';
		$is    = self::state( $id, $results, $things );
		// In the texts of the checks the button has the name that it has beside a step.
		return '<details class="gn-area" data-key="' . esc_attr( 'area-' . $id ) . '"' . ( null === $above && ( $n || $fixed ) ? ' open' : '' ) . '><summary>' . GuardNgin_UI::ic( $id ) . '<b>' . esc_html( GuardNgin_Words::area( $id ) ) . '</b>' . ( '' === $state ? GuardNgin_UI::state( $is[0], $is[1] ) : $state ) . '</summary>' . str_replace( '&quot;Check again&quot;', '&quot;Check this area&quot;', $body ) . '</details>';
	}
}
