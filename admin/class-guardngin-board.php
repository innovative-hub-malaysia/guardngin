<?php
/**
 * What the dashboard shows: how many things to do, "Needs you now", "To do", "Working well".
 *
 * A point is one item of a check. A thing is what a person sees: points with the same words are one thing. What GuardNgin does by
 * itself is no thing to do. What a check could not look at (GuardNgin_Runner::is_gap) is none for a week, but it is not fine either.
 *
 * What a person in wp-admin cannot solve ("who" is team or client, see GuardNgin_Tools::who) is no thing to do here: it is a notice in
 * one calm row, and never "All fine". Only what is urgent keeps its group, whoever solves it: a sign of a break-in, enquiries that get
 * lost, a website that visitors cannot open. The command line knows nothing of this, it says everything.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Board
 */
class GuardNgin_Board {

	/** Everything is checked once a week. A result that is older than this many days says nothing about today. */
	const OLD = 8;

	/**
	 * Does our team get the points of this website by itself? Null = ask, see is_connected(). Only a test sets it.
	 *
	 * @var bool|null
	 */
	public static $connected = null;

	/**
	 * The results as this page needs them. A status or a fix that this version does not know (a check from another version) gives
	 * no warning and is never fine: it counts as not checked.
	 *
	 * @return array
	 */
	private static function results() {
		$fixes = GuardNgin_Fixes::all();
		$all   = GuardNgin_Runner::results();
		foreach ( $all as $id => $r ) {
			foreach ( $r['items'] as $n => $i ) {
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
				if ( GuardNgin_Runner::is_gap( $i ) && GuardNgin_Runner::is_stuck( $i ) === $long && ! in_array( $i['id'], GuardNgin_Runner::ignored(), true ) ) {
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
		// Mostly the server does not let GuardNgin look, and nobody here can change that. The break-in check is never a quiet line.
		$groups = array( 'you' => array(), 'team' => array() );
		foreach ( self::gaps( $results, true ) as $i ) {
			$groups[ 'hacked' === $i['module'] ? 'you' : 'team' ][] = $i;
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
	 * Does the fix of this point run without a person?
	 *
	 * @param array $i Item.
	 * @return bool
	 */
	private static function by_itself( $i ) {
		return 'fix' === $i['status'] && ! empty( GuardNgin_Fixes::all()[ $i['fix'] ]['auto'] );
	}

	/**
	 * Everything that needs something, as the page shows it.
	 *
	 * @param array $results Results of the runner.
	 * @param bool  $whole   All modules, so also say what is wrong with the checks themselves.
	 * @return array now, wait, note: lists of things (words, parts, key, who). own: points that GuardNgin does by itself.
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
		// Nobody knows if these are fine. That is a thing to do, never "All fine".
		$found = array_merge( array_values( $found ), $whole && $results ? self::unsure( $results ) : array() );
		$out   = array( 'now' => array(), 'wait' => array(), 'note' => array(), 'own' => $own );
		foreach ( $found as $thing ) {
			$group = $thing['now'] ? 'now' : ( 'you' === $thing['who'] ? 'wait' : 'note' );
			if ( 'now' !== $group ) {
				// First what one click solves, last what is not for everybody. Of the notices last what is for the client.
				$thing['rank'] = 'note' === $group ? ( 'client' === $thing['who'] ? 2 : ( self::is_first( $thing ) ? 0 : 1 ) ) : ( self::one_click( $thing ) ? 0 : ( self::steps( $thing ) ? 1 : 2 ) );
			}
			$out[ $group ][] = $thing;
		}
		foreach ( array( 'now', 'wait', 'note' ) as $group ) {
			$order = array_keys( $out[ $group ] ); // PHP 7.4 does not keep the order of equal ones.
			array_multisort( array_column( $out[ $group ], 'rank' ), $order, $out[ $group ] );
		}
		return $out;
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
			// A question to a person has a button for each answer.
			foreach ( $i['fix'] && ( ! self::by_itself( $i ) || GuardNgin_Fixes::failed( $i['fix'] ) || GuardNgin_Fixes::question( $i['fix'] ) ) ? array_merge( array( $i['fix'] ), isset( $i['fixes'] ) ? $i['fixes'] : array() ) : array() as $fix ) {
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
		$out = array();
		foreach ( $thing['words']['steps'] as $step ) {
			if ( $fix ? empty( $step['free'] ) : ! isset( $step['do'] ) || 'fix' !== $step['do'] ) {
				$out[] = $step;
			}
		}
		return array( 'Ask ' . GuardNgin_Words::WHO . '.' ) === array_column( $out, 'text' ) ? array() : $out;
	}

	/**
	 * A number of things, with the right word.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	public static function count( $n ) {
		return $n ? $n . ( 1 === $n ? ' thing to do' : ' things to do' ) : 'All fine';
	}

	/**
	 * How many notices there are, and for whom. True also when nobody has started with them.
	 *
	 * @param array $notes Things of the group "note".
	 * @return string Without a full stop. Empty when there are none.
	 */
	private static function for_others( $notes ) {
		$who    = array_count_values( array_column( $notes, 'who' ) ) + array( 'team' => 0, 'client' => 0 );
		$client = $who['client'] ? self::n( $who['client'], 'question is', 'questions are' ) . ' for the owner of the website' : '';
		return ( $who['team'] ? self::n( $who['team'], 'point is', 'points are' ) . ' for ' . GuardNgin_Words::WHO . ( $client ? ', ' : '' ) : '' ) . $client;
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
	 * Title, line and ring at the top. "All fine" stands there only when every part is fine, every check could look and nobody ignored
	 * anything. Without that and with nothing to do it is "Nothing to do", and the line says why.
	 *
	 * @param array $all    Results.
	 * @param array $things Things.
	 * @return array title, line, ring (what is in it, empty = the check mark).
	 */
	private static function top( $all, $things ) {
		$why  = GuardNgin_Schedule::to_come( $all );
		$why .= $why ? ' ' : '';
		$last = self::last( $all );
		$last = $last ? 'Last check ' . self::when( $last ) . '.' : 'Nobody knows when the last check was.';
		$now  = count( $things['now'] );
		$n    = $now + count( $things['wait'] );
		if ( $n ) {
			return array( self::count( $n ), ( $now ? ( 1 === $n ? 'It is urgent. ' : self::n( $now, 'of them is urgent. ', 'of them are urgent. ' ) ) : '' ) . $why . $last, $n );
		}
		$skip   = self::skipped( $all );
		$signs  = count( array_filter( $skip, array( 'GuardNgin_Runner', 'is_sign' ) ) );
		$urgent = 0;
		foreach ( $skip as $i ) {
			$urgent += ! GuardNgin_Runner::is_sign( $i ) && ! GuardNgin_Runner::is_gap( $i ) && self::is_urgent( $i ) ? 1 : 0;
		}
		$gaps  = count( array_unique( array_column( self::gaps( $all, false ), 'module' ) ) );
		$notes = self::for_others( $things['note'] );
		$why .= $gaps ? self::n( $gaps, 'part', 'parts' ) . ' could not be checked. GuardNgin tries again ' . GuardNgin_Schedule::day() . '. ' : '';
		$why .= $notes ? $notes . ', not for you. ' : '';
		$why .= $signs || $urgent ? '' : self::left_out( $skip );
		$last = $why . $last;
		if ( $signs ) {
			return array( self::n( $signs, 'sign of a break-in was ignored', 'signs of a break-in were ignored' ), ( $urgent ? self::n( $urgent, 'more urgent point was ignored. ', 'more urgent points were ignored. ' ) : '' ) . $last, $signs + $urgent );
		}
		if ( $urgent ) {
			return array( self::n( $urgent, 'urgent point was ignored', 'urgent points were ignored' ), $last, $urgent );
		}
		return $why ? array( 'Nothing to do', $last, '0' ) : array( self::count( 0 ), $last, '' );
	}

	/**
	 * How many points are ignored, and where.
	 *
	 * @param array $skip From skipped().
	 * @return string A sentence and a space, or empty.
	 */
	private static function left_out( $skip ) {
		return $skip ? self::n( count( $skip ), 'point', 'points' ) . ' in ' . self::names( array_column( $skip, 'module' ) ) . ( 1 === count( $skip ) ? ' was' : ' were' ) . ' ignored. ' : '';
	}

	/**
	 * The sentence at the top.
	 *
	 * @return string HTML, escaped.
	 */
	public static function summary() {
		$all = self::results();
		return self::say( $all, $all ? self::top( $all, self::things( $all ) ) : array() );
	}

	/**
	 * The same, when it is known already.
	 *
	 * @param array $all Results.
	 * @param array $top From top().
	 * @return string HTML, escaped.
	 */
	private static function say( $all, $top ) {
		return $all ? '<h1 tabindex="-1">' . esc_html( $top[0] ) . '</h1><p>' . esc_html( $top[1] ) . '</p>' : '<h1 tabindex="-1">Not checked yet</h1><p>The first check takes some minutes. Keep the page open until it is finished.</p>';
	}

	/**
	 * The whole dashboard. After every click the page gets it anew.
	 *
	 * @return string HTML, escaped.
	 */
	public static function board() {
		$all    = self::results();
		$things = self::things( $all );
		$top    = $all ? self::top( $all, $things ) : array();
		$rounds = GuardNgin_Runner::history();
		$html   = '<div class="gn-card gn-top" data-round="' . (int) ( $rounds ? end( $rounds )['time'] : 0 ) . '">' . ( $all ? GuardNgin_UI::ring( $top[2] ) : '' ) . '<div class="gn-top-text">' . self::say( $all, $top ) . '<button type="button" class="gn-btn' . ( $all ? '' : ' gn-main' ) . '" data-do="all">Check now</button><p id="gn-progress" role="status" aria-live="polite"></p></div></div>';
		foreach ( array( 'now', 'wait' ) as $group ) {
			if ( $things[ $group ] ) {
				$html .= '<section class="gn-part"><div class="gn-part-head"><h2>' . esc_html( GuardNgin_UI::GROUPS[ $group ] ) . '</h2></div><div class="gn-card gn-list">';
				foreach ( $things[ $group ] as $k => $thing ) {
					$html .= self::thing( $thing, $group, 'now' === $group && 0 === $k );
				}
				$html .= '</div></section>';
			}
		}
		if ( ! $all ) {
			return $html;
		}
		$team = self::is_connected() ? array() : array_filter( $things['note'], static function ( $thing ) {
			return 'team' === $thing['who'];
		} );
		return $html . self::for_team( $team ) . '<section class="gn-part gn-well"><h2>' . esc_html( GuardNgin_UI::GROUPS['fine'] ) . '</h2><div class="gn-card gn-list">' . self::own( $things['own'] ) . self::notes( array_diff_key( $things['note'], $team ) ) . self::areas( $all, $things, $top[1] ) . self::pictures( $all ) . self::tips() . '</div></section>';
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
		$html = '<button type="button" class="gn-btn' . ( $class ? ' ' . esc_attr( $class ) : '' ) . '" data-do="' . esc_attr( $do ) . '"';
		foreach ( $data as $name => $value ) {
			$html .= ' data-' . $name . '="' . esc_attr( $value ) . '"';
		}
		return $html . '>' . esc_html( $text ) . self::about( $about ) . '</button>';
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
	 * Button of a fix. The page asks before it: with the question of the point, with the one of a careful fix, or with the title of
	 * the fix. The question of a point is about its first button: "Remove" and "Keep" are not the same.
	 *
	 * @param string $fix   Fix.
	 * @param array  $i     Item.
	 * @param string $class Class.
	 * @return string HTML, escaped.
	 */
	private static function fix_button( $fix, $i, $class = '' ) {
		$title = GuardNgin_Fixes::all()[ $fix ]['title'];
		$word  = GuardNgin_Words::button( $fix );
		$ask   = isset( $i['confirm'] ) && $fix === $i['fix'] ? $i['confirm'] : GuardNgin_Fixes::question( $fix );
		// "Fix" and "Turn off" are on more than one button. A title of a fix is there only once.
		return self::button( 'fix', $word, array( 'fix' => $fix, 'confirm' => $ask, 'title' => $title, 'module' => $i['module'] ), $class, $title === $word ? '' : GuardNgin_Words::look( $i['id'], $i['title'], $i['detail'] )['text'] );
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
		if ( self::one_click( $thing ) ) {
			$i    = reset( $fixes );
			$note = $say['means'] . ( $say['line'] ? ' ' . $say['line'] : '' );
			return '<div class="gn-row gn-act">' . GuardNgin_UI::sign( $group ) . '<details class="gn-about" data-key="' . esc_attr( $thing['key'] ) . '"><summary class="gn-who"><b><span class="screen-reader-text">' . esc_html( GuardNgin_UI::GROUPS[ $group ] ) . ': </span>' . esc_html( $say['text'] ) . GuardNgin_UI::arrow( 14 ) . '</b> <span>' . esc_html( $note ) . '</span></summary>' . self::parts( $thing, array() ) . '</details>' . self::fix_button( key( $fixes ), $i ) . '</div>';
		}
		$used = array();
		$body = '<div class="gn-in">';
		$list = self::steps( $thing );
		$last = '';
		if ( $list ) {
			$body .= '<ol class="gn-steps">';
			foreach ( $list as $n => $step ) {
				$body .= '<li><span class="gn-n">' . ( $n + 1 ) . '</span><div><p>' . self::rich( $step['text'] ) . '</p>' . self::under( $step, $thing, $fixes, $used ) . '</div></li>';
				$last  = $step['text'];
			}
			$body .= '</ol>';
		} else {
			$last  = 'Ask ' . GuardNgin_Words::WHO;
			$body .= '<p class="gn-strong">' . esc_html( 'now' === $group ? 'Ask ' . GuardNgin_Words::WHO . ' now.' : 'This one is for ' . GuardNgin_Words::WHO . '.' ) . '</p>';
		}
		$more = '';
		foreach ( isset( $used['fix'] ) ? array() : $fixes as $fix => $i ) {
			$more .= self::fix_button( $fix, $i );
		}
		// Lane clean.
		$meant = implode( '', array_map( array( __CLASS__, 'meant' ), $thing['parts'] ) );
		if ( $meant ) {
			$more         .= $meant;
			$used['meant'] = true;
		}
		$kept = array_filter( $thing['parts'], array( 'GuardNgin_Runner', 'is_kept' ) );
		if ( 1 === count( $kept ) ) {
			$more            .= self::repaired( reset( $kept ) );
			$used['repaired'] = true; // Two of them stand each at its own sign, under "Details".
		}
		$body .= $more ? '<div class="gn-btns">' . $more . '</div>' : '';
		$body .= self::details( $thing, $used );
		$body .= 0 === strpos( $last, 'Ask ' . GuardNgin_Words::WHO ) ? '' : '<p class="gn-ask">' . esc_html( 'Not sure? Ask ' . GuardNgin_Words::WHO . '.' ) . '</p>';
		return GuardNgin_UI::fold( $thing['key'], GuardNgin_UI::who( $group, $say['text'], $say['means'] ), $body . '</div>', $open );
	}

	/**
	 * What is under a step: the message, or a button.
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
		if ( 'letter' === $do ) {
			return '<div class="gn-letter">' . esc_html( $thing['words']['letter'] ) . '</div><div class="gn-btns">' . self::button( 'copy', 'Copy message', array(), 'gn-main', $thing['words']['text'] ) . '</div>';
		}
		if ( 'all' === $do ) {
			$html = self::button( 'all', 'Check now', array(), 'gn-main', $thing['words']['text'] );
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
	 * The details of a thing: what the checks say themselves.
	 *
	 * @param array $thing Thing.
	 * @param array $used  Kinds of buttons that are above.
	 * @return string HTML, escaped.
	 */
	private static function details( $thing, $used ) {
		$html = self::parts( $thing, $used );
		return $html ? '<details class="gn-more" data-key="' . esc_attr( $thing['key'] ) . '-more"><summary>Details' . self::about( $thing['words']['text'] ) . GuardNgin_UI::arrow() . '</summary><div>' . $html . '</div></details>' : '';
	}

	/**
	 * What the checks say themselves about a thing. Its fixes are buttons above.
	 *
	 * @param array $thing Thing.
	 * @param array $used  Kinds of buttons that are above.
	 * @return string HTML, escaped.
	 */
	private static function parts( $thing, $used ) {
		$html = '';
		$used = array( 'fix' => true ) + ( 1 === count( $thing['parts'] ) ? array( 'seen' => true ) : array() ) + $used; // In its row already.
		foreach ( $thing['parts'] as $i ) {
			$html .= self::part( $i, $used );
		}
		return $html;
	}

	/**
	 * One point as its check says it, with its buttons.
	 *
	 * @param array $i    Item, with its module.
	 * @param array $used Kinds of buttons that are somewhere else already.
	 * @return string HTML, escaped.
	 */
	private static function part( $i, $used = array() ) {
		$skip  = in_array( $i['id'], GuardNgin_Runner::ignored(), true );
		$where = array( 'hosting' => 'Needs hosting access', 'dns' => 'Needs domain access' );
		$html  = '<p><b>' . esc_html( GuardNgin_Words::plain( $i['title'] ) ) . '</b>' . ( isset( $i['where'], $where[ $i['where'] ] ) ? ' <span class="gn-where">' . $where[ $i['where'] ] . '</span>' : '' ) . '</p>';
		$html .= $i['detail'] ? '<p>' . esc_html( GuardNgin_Words::plain( $i['detail'] ) ) . '</p>' : '';
		$why   = (array) GuardNgin_Settings::get( 'reasons' );
		$html .= $skip && isset( $why[ $i['id'] ] ) ? '<p>' . esc_html( 'Why it is ignored: ' . $why[ $i['id'] ] ) . '</p>' : '';
		$html .= 'ok' !== $i['status'] && GuardNgin_Settings::came_back( $i['id'] ) ? '<p>This point was ignored on this website. It is back, because nobody can ignore it any more: a hacker could hide that way.</p>' : '';
		$back  = 'ok' !== $i['status'] && ! $skip ? GuardNgin_Ignored::why( $i['id'] ) : ''; // lane connect
		$html .= $back ? '<p>' . esc_html( $back ) . '</p>' : '';
		$html .= empty( $i['rule'] ) ? '' : '<p>The rule for .htaccess:</p><pre tabindex="0">' . esc_html( $i['rule'] ) . '</pre>';
		$seen  = isset( $used['seen'] ) ? '' : self::seen( $i );
		$html .= $seen ? '<p>' . esc_html( $seen ) . '</p>' : '';
		$auto  = ! $skip && self::by_itself( $i );
		$bad   = $auto ? GuardNgin_Fixes::failed( $i['fix'] ) : null;
		if ( $bad ) {
			$html .= '<p>' . esc_html( 'GuardNgin tried this by itself on ' . wp_date( 'Y-m-d', $bad['time'] ) . '. It did not work: ' . $bad['message'] . ' It tries again in the next round.' ) . '</p>';
		} elseif ( $auto && GuardNgin_Fixes::question( $i['fix'] ) ) {
			$html .= '<p>GuardNgin does this by itself in the next night. To have it now, press the button.</p>';
		} elseif ( $auto ) {
			$html .= '<p>GuardNgin does this by itself in the next round. To have it now, press "Check again".</p>';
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
		$buttons .= isset( $used['repaired'] ) ? '' : self::repaired( $i );
		$buttons .= isset( $used['ignore'] ) ? '' : self::ignore( $i, $skip );
		return '<div class="gn-item" data-module="' . esc_attr( $i['module'] ) . '">' . $html . ( $buttons ? '<div class="gn-btns">' . $buttons . '</div>' : '' ) . '</div>';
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
		return empty( $i['meant'] ) || 'ask' !== $i['status'] ? '' : self::button( 'meant', $i['meant']['label'], array( 'key' => $i['meant']['slug'], 'item' => $i['meant']['mark'], 'module' => $i['module'], 'confirm' => $i['meant']['ask'] ), 'gn-main', $i['title'] );
	}

	/**
	 * Button "It is repaired", for a sign of a break-in that no check has looked at since. Also when it is ignored.
	 *
	 * @param array $i Item.
	 * @return string HTML, escaped.
	 */
	private static function repaired( $i ) {
		return GuardNgin_Runner::is_kept( $i ) ? self::button( 'repaired', 'It is repaired', array( 'item' => GuardNgin_Fixes::mark( $i ), 'key' => $i['id'], 'module' => $i['module'], 'confirm' => 'Did ' . GuardNgin_Words::WHO . ' look at this?' ), '', GuardNgin_Words::plain( $i['title'] ) ) : '';
	}

	/**
	 * Button "Ignore". Not for an administrator that nobody knows and for changes from outside WordPress: these have a button of
	 * their own.
	 *
	 * @param array $i    Item.
	 * @param bool  $skip Is it ignored now?
	 * @return string HTML, escaped.
	 */
	private static function ignore( $i, $skip = false ) {
		return ( in_array( $i['status'], array( 'fix', 'ask', 'tip' ), true ) || GuardNgin_Runner::is_stuck( $i ) ) && ! in_array( $i['id'], GuardNgin_Settings::FIRM, true ) ? self::button( 'ignore', $skip ? 'Look at this again' : 'Ignore', array( 'item' => $i['id'], 'module' => $i['module'], 'key' => GuardNgin_Ignored::shown( $i ), 'to' => $skip ? 'look' : 'ignore' ), 'gn-plain', GuardNgin_Words::plain( $i['title'] ) ) : '';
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
			return self::button( 'know', 'I know this person: ' . $login, array( 'item' => $login, 'confirm' => 'Do you know who uses the account ' . $login . ', and must it be an administrator?' ) );
		};
		foreach ( array_diff( GuardNgin_Fixes::strangers(), 1 < count( $old ) ? $old : array() ) as $login ) {
			$html .= $one( $login );
		}
		if ( 1 < count( $old ) ) {
			$names = implode( ', ', $old );
			$html .= self::button( 'knowall', 'I know all of these: ' . $names, array( 'item' => wp_json_encode( $old ), 'confirm' => 'Do you know who uses each of these accounts, and must all of them be administrators? ' . $names ) );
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
			$html .= self::button( 'known', 'It is all right', array( 'item' => GuardNgin_Fixes::seen( $i ), 'confirm' => 'Do you know who made each of these changes, and are they all right? This does not confirm administrators.' ) );
		}
		$names = implode( ', ', GuardNgin_Fixes::droppable() );
		if ( '' !== $names ) {
			$html .= self::button( 'dropnames', 'Take out of the list: ' . $names, array( 'confirm' => 'These names have no administrator account. Take them out of the list of known administrators? ' . $names ) );
		}
		return $html;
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
			$html   .= '<li><p class="gn-strong">' . esc_html( end( $texts ) ) . '</p>' . self::part( $i ) . '</li>';
		}
		return $items ? GuardNgin_UI::fold( 'own', GuardNgin_UI::who( 'fine', 'GuardNgin is on it', implode( '. ', array_unique( $texts ) ) . '. Nothing for you to do.' ), '<div class="gn-in"><ul class="gn-lines">' . $html . '</ul></div>' ) : '';
	}

	/**
	 * Is this one of the points that our team should read first?
	 *
	 * @param array $thing Thing.
	 * @return bool
	 */
	private static function is_first( $thing ) {
		return (bool) preg_grep( '~^(security-ssl|updates-core|updates-closed-.+|files-core-missing|house-files-open)$~D', array_column( $thing['parts'], 'id' ) );
	}

	/**
	 * Does our team get the points of this website by itself? Only then may they be folded away here.
	 *
	 * @return bool
	 */
	private static function is_connected() {
		if ( null !== self::$connected ) {
			return self::$connected;
		}
		$is = is_callable( array( 'GuardNgin_Portal', 'status' ) ) ? GuardNgin_Portal::status() : null; // From lane connect.
		return ! empty( $is['ok'] );
	}

	/**
	 * The message for the hosting company, ready to copy.
	 *
	 * @param array $thing Thing.
	 * @return string HTML, escaped. Empty when there is none.
	 */
	private static function letter( $thing ) {
		$say = $thing['words'];
		return $say['letter'] ? '<details class="gn-more" data-key="' . esc_attr( $thing['key'] ) . '-letter"><summary>Message for the hosting company' . self::about( $say['text'] ) . GuardNgin_UI::arrow() . '</summary><div><div class="gn-letter">' . esc_html( $say['letter'] ) . '</div><div class="gn-btns">' . self::button( 'copy', 'Copy message', array(), '', $say['text'] ) . '</div></div></details>' : '';
	}

	/**
	 * What our team solves, when nobody tells them: a block of its own below "To do". Calm, and not one of the things to do, but
	 * the titles are there for everybody who opens this page.
	 *
	 * @param array $notes Things of the group "note" for the team.
	 * @return string HTML, escaped.
	 */
	private static function for_team( $notes ) {
		$rows = array();
		foreach ( $notes as $thing ) {
			$rows[] = GuardNgin_UI::fold( 'team-' . $thing['key'], GuardNgin_UI::who( '', $thing['words']['text'] ), '<div class="gn-in"><p>' . esc_html( $thing['words']['means'] ) . '</p>' . self::letter( $thing ) . self::details( $thing, array() ) . '</div>' );
		}
		return $rows ? '<section class="gn-part gn-team"><div class="gn-part-head"><h2>' . esc_html( 'For ' . GuardNgin_Words::WHO . ': ' . count( $rows ) ) . '</h2><p class="gn-note">You do not have to do anything.</p></div><div class="gn-card gn-list">' . GuardNgin_UI::rows( $rows, 'team-more', 6 ) . '</div></section>' : '';
	}

	/**
	 * What a person here cannot solve, in one calm row: no red, no number of things to do. Under it everything that is known.
	 *
	 * @param array $notes Things of the group "note".
	 * @return string HTML, escaped.
	 */
	private static function notes( $notes ) {
		$html = '';
		foreach ( $notes as $thing ) {
			$say   = $thing['words'];
			$html .= '<li><p class="gn-strong">' . esc_html( $say['text'] ) . '</p><p>' . esc_html( $say['means'] . ( 'client' === $thing['who'] ? ' Only the owner of the website can say what is right here.' : '' ) ) . '</p>' . self::letter( $thing );
			$html .= self::details( $thing, array() ) . '</li>';
		}
		return $notes ? GuardNgin_UI::fold( 'notes', GuardNgin_UI::who( '', self::for_others( $notes ), 'Nothing for you to do. Open this to read what it is about.' ), '<div class="gn-in"><ul class="gn-lines">' . $html . '</ul></div>' ) : '';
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
				if ( ( in_array( $i['status'], array( 'fix', 'ask' ), true ) || GuardNgin_Runner::is_stuck( $i ) ) && in_array( $i['id'], GuardNgin_Runner::ignored(), true ) ) {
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
			$own = self::by_itself( $i ) && ! GuardNgin_Fixes::failed( $i['fix'] ) && ! in_array( $i['id'], GuardNgin_Runner::ignored(), true );
			if ( $i['module'] === $id ? ! $own : 'hacked' === $id && GuardNgin_Runner::is_sign( $i ) ) {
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
	 * What nobody can check on this website, as sentences. That is no work and no danger, but nobody may think that it was checked.
	 *
	 * @param array $results Results.
	 * @return string
	 */
	private static function blind( $results ) {
		$say = array();
		foreach ( $results as $r ) {
			foreach ( $r['items'] as $i ) {
				if ( isset( $i['unknown'] ) && 'never' === $i['unknown'] && 'info' === $i['status'] && ! in_array( $i['id'], GuardNgin_Runner::ignored(), true ) ) {
					$say[] = rtrim( GuardNgin_Words::look( $i['id'], $i['title'], $i['detail'] )['text'], '. ' ) . '.';
				}
			}
		}
		$say  = array_values( array_unique( $say ) );
		$more = count( $say ) > 3 ? count( $say ) - 2 : 0;
		return implode( ' ', $more ? array_slice( $say, 0, 2 ) : $say ) . ( $more ? ' ' . $more . ' more points cannot be checked here.' : '' );
	}

	/**
	 * The parts of the website, in one row. Under it one row for each of them.
	 *
	 * @param array  $results Results.
	 * @param array  $things  Things.
	 * @param string $top     The line at the top of the page.
	 * @return string HTML, escaped.
	 */
	private static function areas( $results, $things, $top ) {
		$above = array();
		foreach ( array_merge( $things['now'], $things['wait'], $things['note'] ) as $thing ) {
			foreach ( $thing['parts'] as $i ) {
				$above[] = $i['id'];
			}
		}
		$fine = array();
		$html = array( '', '' );
		foreach ( array_keys( GuardNgin_Runner::modules() ) as $id ) {
			$is_fine = ! self::against( $id, $results );
			if ( $is_fine ) {
				$fine[] = GuardNgin_Words::area( $id );
			}
			$html[ $is_fine ? 0 : 1 ] .= self::card( $id, $above );
		}
		$n    = count( $fine );
		$more = $n > 5 ? $n - 4 : 0;
		$note = $n ? implode( ', ', $more ? array_slice( $fine, 0, 4 ) : $fine ) . ( $more ? ' and ' . $more . ' more' : '' ) . '.' : 'Open this to see each one.';
		// An ignored point must not be forgotten, and not be hidden from the next person. Without anything to do the top says it.
		$skip  = self::left_out( self::skipped( $results ) );
		$note .= $skip && false === strpos( $top, $skip ) ? ' ' . $skip : '';
		$note  = rtrim( preg_replace( '~ +~', ' ', $note . ' ' . self::blind( $results ) ) );
		$all   = count( GuardNgin_Runner::modules() );
		$say   = $n === $all ? 'All ' . $all . ' areas are fine' : $n . ' of ' . $all . ( 1 === $n ? ' areas is fine' : ' areas are fine' );
		if ( array_intersect( GuardNgin_Runner::missing( $results ), array_keys( $results ) ) ) {
			$say = $n . ' of ' . $all . ( 1 === $n ? ' areas was' : ' areas were' ) . ' fine before the update';
		}
		return GuardNgin_UI::fold( 'areas', GuardNgin_UI::who( $n ? 'fine' : '', $say, $note ), '<div class="gn-areas">' . $html[0] . $html[1] . '</div>' );
	}

	/**
	 * What the smaller pictures save for visitors.
	 *
	 * @param array $results Results.
	 * @return string HTML, escaped.
	 */
	private static function pictures( $results ) {
		$items = isset( $results['pictures'] ) ? $results['pictures']['items'] : array();
		$wait  = '';
		foreach ( $items as $i ) {
			if ( 'pictures-webp' === $i['id'] && preg_match( '~^\d+ of \d+ pictures waits?\.(?: About \d+ more (?:night|day)s?\.)?~', $i['detail'], $m ) ) {
				$wait = '. ' . $m[0];
			}
		}
		foreach ( $items as $i ) {
			if ( 'pictures-saved' === $i['id'] && preg_match( '~(\d+)%~', $i['title'], $less ) && preg_match( '~([\d.]+ [KMG]B) before, ([\d.]+ [KMG]B) now~', $i['detail'], $size ) ) {
				return '<div class="gn-row">' . GuardNgin_UI::who( '', $i['title'], $size[2] . ' now, ' . $size[1] . ' before' . $wait, '<span class="gn-bar"><i style="width:' . max( 1, 100 - (int) $less[1] ) . '%"></i></span>' ) . '</div>';
			}
		}
		return '';
	}

	/**
	 * Ideas for the client, in one row. They would change how the website looks or what it says: a button only when Undo is one click.
	 *
	 * @return string HTML, escaped. Empty when there are none.
	 */
	public static function tips() {
		$tips = GuardNgin_Runner::tips( self::results() );
		$html = '';
		foreach ( $tips as $i ) {
			$say   = empty( $i['say'] ) ? array( '', '' ) : array( '<div class="gn-letter">' . esc_html( $i['say'] ) . '</div>', self::button( 'copy', 'Copy message', array(), '', GuardNgin_Words::plain( $i['title'] ) ) );
			$html .= '<li><p class="gn-strong">' . esc_html( GuardNgin_Words::plain( $i['title'] ) ) . '</p>' . $say[0] . '<p>' . esc_html( GuardNgin_Words::plain( $i['detail'] ) ) . '</p><div class="gn-btns">' . $say[1] . ( $i['fix'] ? self::fix_button( $i['fix'], $i ) : '' ) . self::ignore( $i ) . '</div></li>';
		}
		$n = count( $tips );
		return $n ? GuardNgin_UI::fold( 'tips', GuardNgin_UI::who( '', $n . ( 1 === $n ? ' idea' : ' ideas' ) . ' for the client', 'Ask the client first: this changes how the website looks or what it says.' ), '<div class="gn-in"><ul class="gn-lines">' . $html . '</ul></div>' ) : '';
	}

	/**
	 * What a line in an area is, in a word. The colour or the weight of the letters alone says nothing to many people.
	 *
	 * @param array $i Item.
	 * @return string
	 */
	private static function tag( $i ) {
		if ( in_array( $i['id'], GuardNgin_Runner::ignored(), true ) ) {
			return 'Ignored';
		}
		if ( isset( $i['unknown'] ) && ( 'info' === $i['status'] || GuardNgin_Runner::is_gap( $i ) ) ) {
			return 'Not checked';
		}
		if ( self::by_itself( $i ) && ! GuardNgin_Fixes::failed( $i['fix'] ) ) {
			return 'GuardNgin is on it';
		}
		if ( in_array( $i['status'], array( 'fix', 'ask' ), true ) ) {
			$who = GuardNgin_Tools::who( $i );
			if ( 'you' !== $who && ! self::is_urgent( $i ) ) {
				return 'client' === $who ? 'For the owner' : 'For ' . GuardNgin_Words::WHO;
			}
			return GuardNgin_UI::GROUPS[ self::is_urgent( $i ) ? 'now' : 'wait' ];
		}
		return 'ok' === $i['status'] ? 'OK' : 'Info';
	}

	/**
	 * One part of the website: when it was checked, and every line of its check.
	 *
	 * @param string $id    Module.
	 * @param array  $above Points that stand above on the same page already: here they are only named. Without it, the part
	 *                      is alone, and is open when there is something to do.
	 * @return string HTML, escaped.
	 */
	public static function card( $id, $above = null ) {
		$results = self::results();
		$r       = isset( $results[ $id ] ) ? $results[ $id ] : null;
		$things  = self::things( $r ? array( $id => $r ) : array(), false );
		$n       = count( $things['now'] ) + count( $things['wait'] );
		$order   = array_flip( array( 'ask', 'fix', 'info', 'tip', 'ok' ) );
		$lines   = array_fill_keys( array_keys( $order ), '' );
		foreach ( $r ? $r['items'] : array() as $i ) {
			$i    += array( 'module' => $id );
			$skip  = in_array( $i['id'], GuardNgin_Runner::ignored(), true );
			if ( ( 'tip' === $i['status'] && ! $skip ) || ( 'ok' === $i['status'] && '' === $i['title'] ) ) {
				continue; // An idea has its own row.
			}
			$say                    = in_array( $i['id'], (array) $above, true ) ? '<p>' . esc_html( GuardNgin_Runner::is_gap( $i ) ? GuardNgin_Words::plain( $i['title'] ) : GuardNgin_Words::look( $i['id'], $i['title'], $i['detail'] )['text'] ) . '. <span class="gn-note">See above.</span></p>' : self::part( $i );
			$lines[ $i['status'] ] .= '<li class="gn-is-' . esc_attr( $skip ? 'skip' : $i['status'] ) . '"><span class="gn-tag">' . esc_html( self::tag( $i ) ) . '</span>' . $say . '</li>';
		}
		$fixed = $r ? GuardNgin_Fixes::done_for( $id, $r['time'] ) : array();
		// Why it is not fine, or that a part of it was not looked at.
		$why   = self::against( $id, $results );
		$skip  = $r ? count( self::skipped( array( $id => $r ) ) ) : 0;
		$gaps  = isset( $why['gaps'] ) ? count( $why['gaps'] ) : 0;
		$old   = isset( $why['old'] ) ? ( $why['old'] < 0 ? 'nobody knows when it was checked' : 'not checked for ' . $why['old'] . ' days' ) : ( isset( $why['stopped'] ) ? 'the last check did not finish' : '' );
		$note  = array_filter( array( $n ? self::count( $n ) : '', self::for_others( $things['note'] ), $things['own'] ? 'GuardNgin is on it' : '', $skip ? $skip . ' ignored' : '', isset( $why['signs'] ) ? 'signs in ' . self::names( $why['signs'] ) : '', $old, ! $why && ! $things['own'] ? 'fine' : '', $gaps ? $gaps . ' not checked' : '' ) );
		$note  = $r ? ucfirst( implode( ', ', $note ) ) : 'Not checked yet';
		// What nobody can check here is said, and is no gap.
		$never = $r && ! $why ? self::blind( array( $id => $r ) ) : '';
		$note .= $never ? '. ' . $never : '';
		$body  = '<div class="gn-in" data-module="' . esc_attr( $id ) . '"><div class="gn-btns">' . self::button( 'check', 'Check again', array(), '', GuardNgin_Words::area( $id ) );
		$body .= $r ? '<span class="gn-note gn-time">' . esc_html( ( $r['time'] ? 'Checked ' . self::when( $r['time'] ) . ( isset( $r['seconds'] ) ? ', ' . $r['seconds'] . ' s' : '' ) : 'Nobody knows when this was checked' ) . '.' . ( isset( $r['part'] ) ? ' Important points: ' . self::when( $r['part'] ) . '.' : '' ) ) . '</span>' : '';
		$body .= '</div>' . ( $fixed ? '<p class="gn-fixed"><b>Fixed by itself:</b> ' . esc_html( implode( ' ', $fixed ) ) . '</p>' : '' );
		$body .= '<ul class="gn-lines">' . implode( '', $lines ) . '</ul></div>';
		// Only a notice: no sign for something to do, and none for fine.
		$calm  = $things['note'] && ! $n && ! $skip && ! $gaps && ! $old;
		$sign  = isset( $why['signs'] ) || $things['now'] ? 'now' : ( $why ? 'wait' : 'fine' );
		$head  = ( $calm && 'wait' === $sign ? '<span class="gn-nosign"></span>' : GuardNgin_UI::sign( $sign ) ) . '<span class="gn-who"><b>' . esc_html( GuardNgin_Words::area( $id ) ) . '</b></span> <span class="gn-note">' . esc_html( $note ) . '</span>';
		return GuardNgin_UI::fold( 'area-' . $id, $head, $body, null === $above && ( $n || $fixed ) );
	}
}
