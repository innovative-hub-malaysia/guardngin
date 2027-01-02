<?php
/**
 * The look back: which enquiries from before GuardNgin were saved while their email failed?
 *
 * The saved enquiries are compared with the records of the mail plugins, also of deleted ones. In pieces of time, so that
 * a big website needs neither much memory nor one long request. Only numbers and times are kept.
 *
 * What it says has to be proven. A time that fits is no proof: other emails of the website fail, too.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Vault_Past
 */
class GuardNgin_Vault_Past {

	/** Option: the result, see finish(). */
	const OPTION = GuardNgin_Vault::PAST;

	/** Lines of one table that are read at once. */
	const PIECE = 5000;

	/** Seconds between an enquiry and its failed email, or between the copies of two plugins. */
	const NEAR = 90;

	/** The same for an answer that has to be proven. */
	const SURE = 15;

	/** Two time zones are at most so many seconds apart. */
	const ZONES = 26 * HOUR_IN_SECONDS;

	/**
	 * The longest silence, in seconds. A line shows that the mail plugin was on at that time, and a post shows the time zone.
	 * For a month it is likely that nobody changed that and changed it back. More would be a guess.
	 */
	const SILENT = 31 * DAY_IN_SECONDS;

	/** One line of so many can be without an enquiry: somebody deleted that one. With more of them the clock can be wrong. */
	const ALONE = 10;

	/** "Divi Contact Form DB" saved many enquiries twice, at most so many seconds apart. The same as in Form Vault. */
	const TWICE = 2;

	/** What is known about the email of an enquiry. FOUND = the look back found it, now or earlier. PARTLY = one failed, another one went out. */
	const SENT   = GuardNgin_Vault_Link::SENT;
	const FAILED = GuardNgin_Vault_Link::FAILED;
	const UNSURE = GuardNgin_Vault_Link::UNSURE;
	const FOUND  = 11;
	const PARTLY = 12;

	/** Kinds of forms, for "which form sent this email". 3 = both. */
	const CF7  = 1;
	const DIVI = 2;

	/**
	 * The records of the mail plugins. time: its column, and how the time is written, see when(). bad, good: which lines
	 * failed and which went out. today: the plugin, when an error is in there also without a setting. A record of failures
	 * only says nothing about the emails that went out. code: the column that says which code sent it. to: the ones with the
	 * addresses.
	 */
	const RECORDS = array(
		'easywpsmtp_debug_events' => array(
			'time'  => array( 'created_at', 'utc' ),
			'bad'   => 'event_type = 0',
			'good'  => '',
			'today' => 'Easy WP SMTP',
			'code'  => 'initiator',
			'to'    => array(),
		),
		'wpmailsmtp_debug_events' => array(
			'time'  => array( 'created_at', 'utc' ),
			'bad'   => 'event_type = 0',
			'good'  => '',
			'today' => 'WP Mail SMTP',
			'code'  => 'initiator',
			'to'    => array(),
		),
		// "success" is 1, or the text of the error. The time is a Unix time plus the time zone of the website.
		'post_smtp_logs'          => array(
			'time'  => array( 'time', 'moved' ),
			'bad'   => "success NOT IN ( '1', 'WARN', 'In Queue', 'Sent ( ** Fallback ** )' )",
			'good'  => "success IN ( '1', 'Sent ( ** Fallback ** )' )",
			'today' => '',
			'code'  => '',
			'to'    => array( 'original_to', 'to_header' ),
		),
		'fsmpt_email_logs'        => array(
			'time'  => array( 'created_at', 'local' ),
			'bad'   => "status = 'failed'",
			'good'  => "status = 'sent'",
			'today' => '',
			'code'  => '',
			'to'    => array( 'to' ),
		),
	);

	/** lane 155. The column with the words of the mail server, in the same records. */
	const WORDS = array( 'easywpsmtp_debug_events' => 'content', 'wpmailsmtp_debug_events' => 'content', 'post_smtp_logs' => 'success', 'fsmpt_email_logs' => 'response' );

	/** lane 155. So many failed emails of one record are enough to say why they fail. */
	const NEWEST = 500;

	/**
	 * The piece of time that is read now: from this Unix time on, and everything before $to is complete.
	 *
	 * @var int
	 */
	private static $from = 0;
	private static $to   = 0;

	/**
	 * Look back. Once, and again when Form Vault got more old enquiries or more functions.
	 *
	 * Form Vault gets the ones that were not sent, the ones that were sent when a record says that, and the periods in
	 * which everything was compared. For "possibly" it has no mark: their seconds are left out of these periods.
	 *
	 * @param GuardNgin_Job|null $job Keeps the place between two requests. Null = without a stop.
	 * @return array|null See finish(). Null = there is more to do.
	 */
	public static function look( $job = null ) {
		$old   = get_option( self::OPTION );
		$old   = is_array( $old ) ? $old : array();
		$works = GuardNgin_Vault_Link::works();
		$can   = $works ? GuardNgin_Vault_Link::marks() : array();
		$moved = $works ? GuardNgin_Vault_Link::import() : array();
		$moved = $moved ? (int) $moved['moved'] : 0;
		$p     = $job && isset( $job->data['past'] ) ? $job->data['past'] : array();
		if ( ! $p && isset( $old['whole'] ) && ! array_diff( $can, $old['marked'] ) && $moved <= $old['moved'] ) {
			return $old;
		}
		$can = GuardNgin_Site::readonly() ? array() : $can;
		if ( ! $p ) {
			// What GuardNgin itself counts since then comes on top, never twice.
			$live = GuardNgin_Vault::unsent();
			$p    = array(
				'until'  => isset( $old['until'] ) ? $old['until'] : ( $live['first'] ? $live['first'] : time() ),
				'now'    => time() - self::NEAR, // Not up to this second: an enquiry can be on its way.
				'moved'  => $moved,
				'marked' => $can,
				'tables' => array_keys( self::RECORDS ),
				'zone'   => self::zone(),
				'last'   => 0,
				'log'    => 0,
				'start'  => 0,       // The first line of a record.
				'runs'   => array(), // The periods that each record covers,
				'whole'  => array(), // and all of them together.
				'gaps'   => array(), // Periods that could not be read, or that do not fit to the enquiries.
				'skip'   => array(), // Seconds of enquiries that Form Vault must not call "checked", the newest ones,
				'blind'  => 0,       // and all of the time until here.
				'from'   => 0,
				'done'   => false,
				'bad'    => array( 0, 0, 0 ), // Number, first, last.
				'maybe'  => array( 0, 0, 0 ),
				'out'    => array(),
				'clean'  => 0,
				'before' => 0,
				'other'  => 0,
			);
		}
		$forms = self::forms() + array( 'counts' => $works && null !== GuardNgin_Vault_Link::counts() );
		do {
			$p = $p['tables'] ? self::cover( $p ) : self::piece( $p, $old, $forms, $can );
			if ( $job ) {
				$job->data['past'] = $p;
			}
		} while ( ! $p['done'] && GuardNgin_Job::more() );
		return $p['done'] ? self::finish( $p, $old, $can ) : null;
	}

	/**
	 * The result.
	 *
	 * @param array    $p   What was found.
	 * @param array    $old Result of an earlier look.
	 * @param string[] $can What Form Vault can do.
	 * @return array n, first, last: enquiries that were not sent. out, out_first, out_last, times, kinds: those of them that
	 *               are not in Form Vault, for the day when they are. maybe, maybe_first, maybe_last: possibly not sent.
	 *               clean: compared, and nothing was found. before, other: not known, from before the record starts or from
	 *               another time without a record. start: the first line of a record. whole: the periods that the
	 *               records cover, the newest ones. open: does the last one go on until now? log: is there a record? until:
	 *               GuardNgin itself counts since then. marked, moved: what Form Vault could do and had at that time. told:
	 *               when a person said that the client knows.
	 */
	private static function finish( $p, $old, $can ) {
		sort( $p['out'] );
		$times = array_column( $p['out'], 0 );
		$skip  = array_map(
			static function ( $time ) {
				return array( $time, $time );
			},
			$p['skip']
		);
		$whole = self::without( $p['whole'], $p['gaps'] );
		$tell  = self::without( $whole, array_merge( $skip, array( array( 0, $p['blind'] ) ) ) );
		// Form Vault keeps 100 periods, the newest ones.
		foreach ( $can ? array_slice( $tell, -95 ) : array() as $w ) {
			GuardNgin_Vault_Link::checked( $w[0], $w[1] );
		}
		$new = array(
			'n'           => $p['bad'][0],
			'first'       => $p['bad'][1],
			'last'        => $p['bad'][2],
			'out'         => count( $times ),
			'out_first'   => $times ? $times[0] : 0,
			'out_last'    => $times ? end( $times ) : 0,
			'times'       => $times,
			'kinds'       => array_column( $p['out'], 1 ),
			'maybe'       => $p['maybe'][0],
			'maybe_first' => $p['maybe'][1],
			'maybe_last'  => $p['maybe'][2],
			'clean'       => $p['clean'],
			'before'      => $p['before'],
			'other'       => $p['other'],
			'start'       => $p['whole'] ? $p['start'] : 0,
			'whole'       => array_slice( $whole, -20 ),
			'open'        => $whole && end( $whole )[1] >= min( $p['until'], $p['now'] ) ? 1 : 0,
			'log'         => $p['log'] || ! empty( $old['log'] ) ? 1 : 0,
			'told'        => isset( $old['told'] ) ? $old['told'] : 0,
			'marked'      => $p['marked'],
			'moved'       => $p['moved'],
			'until'       => $p['until'],
		);
		if ( isset( $old['n'] ) && $old['n'] > $new['n'] ) {
			// Somebody deleted enquiries or a record meanwhile. What was found stays found.
			$new = array_intersect_key( $old, array_flip( array( 'n', 'first', 'last' ) ) ) + $new;
		}
		if ( ! GuardNgin_Site::readonly() ) {
			update_option( self::OPTION, $new, false );
		}
		return $new;
	}

	/**
	 * Which time does a record cover? From its first line to the last one, as long as no number is missing: somebody deleted
	 * lines then, and nobody knows what was in them. A plugin that keeps only some days has no old lines, so it starts later.
	 *
	 * A record of failures is silent when nothing fails, and also when its plugin is off, so there is a limit: SILENT. One in
	 * the time of the website covers only the time of which the time zone is known, see zone().
	 *
	 * @param array $p Place and findings.
	 * @return array The same.
	 * @throws RuntimeException When the database gives an error.
	 */
	private static function cover( $p ) {
		global $wpdb;
		$name  = $p['tables'][0];
		$table = $wpdb->prefix . $name;
		$r     = self::RECORDS[ $name ];
		$rows  = array();
		$there = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB
		self::answered();
		if ( $there ) {
			$p['log'] = 1;
			$rows     = (array) $wpdb->get_results( "SELECT id, {$r['time'][0]} FROM $table WHERE id > {$p['last']} ORDER BY id LIMIT " . self::PIECE, ARRAY_N ); // phpcs:ignore WordPress.DB
			self::answered();
		}
		$all = isset( $p['now_in'] ) ? $p['now_in'] : array();
		foreach ( $rows as $row ) {
			$t = self::when( $row[1], $r['time'][1] );
			$n = count( $all ) - 1;
			if ( ! $t ) {
				continue; // The next number does not follow then.
			}
			if ( $n < 0 || (int) $row[0] !== $all[ $n ][2] + 1 || ( ! $r['good'] && $t - $all[ $n ][1] > self::SILENT ) ) {
				$all[] = array( $t, $t, (int) $row[0] );
			} else {
				$all[ $n ] = array( min( $all[ $n ][0], $t ), max( $all[ $n ][1], $t ), (int) $row[0] );
			}
		}
		// Thousands of single lines that stand alone cover nothing.
		$last = array_pop( $all );
		$all  = array_filter(
			$all,
			static function ( $w ) {
				return $w[1] > $w[0];
			}
		);
		$all  = array_slice( array_values( $all ), -1000 );
		$all  = array_merge( $all, $last ? array( $last ) : array() );
		if ( count( $rows ) >= self::PIECE ) {
			$p['last']   = (int) end( $rows )[0];
			$p['now_in'] = $all;
			return $p;
		}
		// A record of failures says something about today only when its plugin sends the emails today.
		if ( $last && $r['today'] && $p['now'] - $last[1] <= self::SILENT && GuardNgin_Way::now() === $r['today'] ) {
			$all[ count( $all ) - 1 ][1] = max( $last[1], $p['now'] );
		}
		$runs = self::merge( self::both( $all, array( array( 0, PHP_INT_MAX ) ) ) );
		$utc  = 'utc' === $r['time'][1];
		if ( $runs ) {
			// Not sure when it was: then as early as it can be.
			$first      = $utc || self::within( $p['zone']['is'], $runs[0][0] ) >= 0 ? $runs[0][0] : $runs[0][0] - self::ZONES;
			$p['start'] = $p['start'] ? min( $p['start'], $first ) : $first;
		}
		$p['runs'][ $name ] = $utc ? $runs : self::both( $runs, $p['zone']['is'] );
		unset( $p['now_in'] );
		$p['last'] = 0;
		array_shift( $p['tables'] );
		if ( ! $p['tables'] ) {
			$p['whole'] = self::merge( array_merge( ...array_values( $p['runs'] ) ) );
		}
		return $p;
	}

	/**
	 * When was the time zone of the website the one of today? Some plugins write only the time of the website, and WordPress
	 * keeps nowhere when somebody changed the zone. But it writes both times of each post.
	 *
	 * @return array[] is: the periods with the zone of today: there is a post at both ends, and never more than SILENT between
	 *                 two of them. not: those with another one. All other time is not known.
	 * @throws RuntimeException When the database gives an error.
	 */
	private static function zone() {
		global $wpdb;
		// The last change is always made at that moment. The date of a post can be any date that a person likes.
		$gmt  = "CASE WHEN post_modified_gmt > '1971-01-01 00:00:00' THEN post_modified_gmt ELSE post_date_gmt END";
		$here = "CASE WHEN post_modified_gmt > '1971-01-01 00:00:00' THEN post_modified ELSE post_date END";
		// One line for each day, also on a website with 100,000 posts.
		$rows = (array) $wpdb->get_results( "SELECT MIN( $gmt ), MAX( $gmt ), ROUND( ( TO_SECONDS( $here ) - TO_SECONDS( $gmt ) ) / 60 ) AS minutes FROM $wpdb->posts WHERE $gmt > '1971-01-01 00:00:00' AND $here > '1971-01-01 00:00:00' GROUP BY SUBSTR( $gmt, 1, 10 ), minutes", ARRAY_N ); // phpcs:ignore WordPress.DB
		self::answered();
		$zone = wp_timezone();
		$now  = time();
		$all  = array( array( $now, true ) );
		foreach ( $rows as $r ) {
			foreach ( array( $r[0], $r[1] ) as $t ) {
				$t = (int) strtotime( $t . ' UTC' );
				if ( $t > 0 && $t < $now ) {
					$all[] = array( $t, (int) $r[2] * 60 === $zone->getOffset( new DateTime( "@$t" ) ) );
				}
			}
		}
		sort( $all );
		// With the wrong zone a time moves by up to ZONES, also into the periods beside it.
		$not = array();
		$gap = array( array( 0, $all[0][0] + self::ZONES ) );
		foreach ( $all as $i => $b ) {
			$a = $all[ max( 0, $i - 1 ) ];
			if ( ! $a[1] || ! $b[1] ) {
				$not[] = array( $a[0] - self::ZONES, $b[0] + self::ZONES );
			} elseif ( $b[0] - $a[0] > self::SILENT ) {
				$gap[] = array( $a[0] - self::ZONES, $b[0] + self::ZONES );
			}
		}
		// The end of summer time: one hour comes twice, and nobody knows which one of them it was.
		$last  = null;
		$jumps = $zone->getTransitions( $all[0][0], $now );
		foreach ( $jumps ? $jumps : array() as $j ) {
			if ( null !== $last && $j['offset'] < $last ) {
				$gap[] = array( $j['ts'] - $last + $j['offset'], $j['ts'] + $last - $j['offset'] );
			}
			$last = $j['offset'];
		}
		$not = self::merge( $not );
		return array(
			'is'  => self::without( array( array( $all[0][0], $now ) ), array_merge( $gap, $not ) ),
			'not' => $not,
		);
	}

	/**
	 * The next piece of time: everything from $p['from'] on, until a table has more than PIECE lines.
	 *
	 * @param array    $p     Place and findings.
	 * @param array    $old   Result of an earlier look.
	 * @param array    $forms See forms().
	 * @param string[] $can   What Form Vault can do.
	 * @return array The same, with $p['from'] = the next piece.
	 * @throws RuntimeException When the database gives an error.
	 */
	private static function piece( $p, $old, $forms, $can ) {
		self::$from = $p['from'];
		self::$to   = PHP_INT_MAX;
		$lists      = self::read();
		$lines      = self::emails( $forms, $p['zone'] );
		$to         = self::stop( $lists, $p );
		$inside     = static function ( $list ) use ( $to ) {
			return array_filter(
				$list,
				static function ( $e ) use ( $to ) {
					return $e[0] < $to;
				}
			);
		};
		$all        = self::enquiries( array_map( $inside, $lists ), (array) GuardNgin_Vault::partly()['ids'] );
		$bad        = array_values( $inside( $lines[0] ) );
		$good       = array_values( $inside( $lines[1] ) );
		list( $bad, $good ) = self::fit( $p, $to, $lists, $bad, $good );

		// Found earlier, when they were not in Form Vault. The record of the emails can be gone since.
		$gone = array();
		foreach ( isset( $old['times'] ) ? $old['times'] : array() as $i => $time ) {
			if ( $time >= $p['from'] && $time < $to ) {
				$key          = $time . ' ' . $old['kinds'][ $i ];
				$gone[ $key ] = isset( $gone[ $key ] ) ? $gone[ $key ] + 1 : 1;
			}
		}
		foreach ( $all as $i => $e ) {
			$key = $e['time'] . ' ' . $e['kind'];
			if ( ! $e['mail'] && ! empty( $gone[ $key ] ) ) {
				--$gone[ $key ];
				$all[ $i ]['mail'] = self::FOUND;
			}
		}
		$all = self::judge( $all, $bad, $good );
		foreach ( $all as $i => $e ) {
			// Its own time is not sure, so what happened at that time proves nothing.
			$all[ $i ]['sure'] = ! $e['here'] || self::within( $p['zone']['is'], $e['time'] ) >= 0;
			if ( ! $all[ $i ]['sure'] && ! $e['known'] && $e['mail'] ) {
				$all[ $i ]['mail'] = self::UNSURE;
			}
		}

		$mark = array( self::FOUND => array(), self::SENT => array() );
		foreach ( $all as $e ) {
			$time = $e['time'];
			$here = 0 === strpos( $e['row'], GuardNgin_Vault_Link::TABLE . ' ' );
			if ( $here && ! $e['known'] && isset( $mark[ $e['mail'] ] ) ) {
				$mark[ $e['mail'] ][] = $e;
			}
			if ( $here && in_array( $e['mail'], array( self::UNSURE, self::PARTLY ), true ) ) {
				$p['skip'][] = $time; // Form Vault would say "No failure found".
			}
			if ( $time >= $p['until'] ) {
				continue; // GuardNgin itself was there.
			}
			if ( in_array( $e['mail'], array( self::FAILED, self::FOUND ), true ) ) {
				$p['bad'] = self::add( $p['bad'], $time );
				if ( ! $here ) {
					$p['out'][] = array( $time, $e['kind'] );
				}
			} elseif ( self::UNSURE === $e['mail'] ) {
				// What Contact Form 7 says itself is in the number of Form Vault, when it counts.
				if ( ! $e['known'] || ! $forms['counts'] ) {
					$p['maybe'] = self::add( $p['maybe'], $time );
				}
			} elseif ( $e['mail'] || $time > $p['now'] ) {
				continue;
			} elseif ( $e['sure'] && self::within( $p['whole'], $time ) >= 0 && self::within( $p['gaps'], $time ) < 0 ) {
				++$p['clean'];
			} else {
				++$p[ $p['whole'] && $time < $p['start'] ? 'before' : 'other' ];
			}
		}
		foreach ( $gone as $key => $n ) {
			// Deleted in the old plugin, and never moved.
			while ( $n-- > 0 ) {
				$one        = array_map( 'intval', explode( ' ', $key ) );
				$p['bad']   = self::add( $p['bad'], $one[0] );
				$p['out'][] = $one;
			}
		}
		if ( $can ) {
			self::mark( $mark, $lists );
		}
		sort( $p['skip'] );
		if ( count( $p['skip'] ) > 95 ) {
			$p['blind'] = $p['skip'][ count( $p['skip'] ) - 96 ];
			$p['skip']  = array_slice( $p['skip'], -95 );
		}
		$p['from'] = $to;
		$p['done'] = PHP_INT_MAX === $to;
		return $p;
	}

	/**
	 * Tell Form Vault. By the second, as long as it has only one enquiry of that second: this marks all of them.
	 *
	 * @param array $mark  FOUND and SENT, each with its enquiries.
	 * @param array $lists See read().
	 */
	private static function mark( $mark, $lists ) {
		$many = array_count_values( array_merge( array_column( $lists['real'], 0 ), array_column( $lists['spam'], 0 ) ) );
		foreach ( $mark as $what => $some ) {
			$times = array();
			foreach ( $some as $e ) {
				if ( 1 === $many[ $e['time'] ] ) {
					$times[] = $e['time'];
					continue;
				}
				$id = (int) explode( ' ', $e['row'] )[1];
				self::SENT === $what ? GuardNgin_Vault_Link::sent( array(), $id ) : GuardNgin_Vault_Link::unsent( array(), $id );
			}
			sort( $times );
			if ( $times ) {
				self::SENT === $what ? GuardNgin_Vault_Link::sent( $times ) : GuardNgin_Vault_Link::unsent( $times );
			}
		}
	}

	/**
	 * One more in a number with its first and last time.
	 *
	 * @param int[] $sum  Number, first, last.
	 * @param int   $time Unix time.
	 * @return int[]
	 */
	private static function add( $sum, $time ) {
		return array( $sum[0] + 1, $sum[0] ? min( $sum[1], $time ) : $time, max( $sum[2], $time ) );
	}

	/**
	 * In which one of these periods is this second?
	 *
	 * @param array $list Periods, see merge().
	 * @param int   $time Unix time.
	 * @return int Its place in the list, -1 = in none.
	 */
	private static function within( $list, $time ) {
		$low  = 0;
		$high = count( $list );
		while ( $low < $high ) {
			$mid = intdiv( $low + $high, 2 );
			if ( $list[ $mid ][1] < $time ) {
				$low = $mid + 1;
			} else {
				$high = $mid;
			}
		}
		return isset( $list[ $low ] ) && $list[ $low ][0] <= $time ? $low : -1;
	}

	/**
	 * Periods, sorted, and those that touch each other as one.
	 *
	 * @param array $list Periods.
	 * @return array
	 */
	private static function merge( $list ) {
		sort( $list );
		$out = array();
		foreach ( $list as $w ) {
			$n = count( $out ) - 1;
			if ( $n >= 0 && $w[0] <= $out[ $n ][1] + 1 ) {
				$out[ $n ][1] = max( $out[ $n ][1], $w[1] );
			} else {
				$out[] = $w;
			}
		}
		return $out;
	}

	/**
	 * The time that is in both lists.
	 *
	 * @param array $a Periods.
	 * @param array $b Periods.
	 * @return array Periods.
	 */
	private static function both( $a, $b ) {
		$out = array();
		foreach ( $a as $w ) {
			foreach ( $b as $x ) {
				if ( min( $w[1], $x[1] ) > max( $w[0], $x[0] ) ) {
					$out[] = array( max( $w[0], $x[0] ), min( $w[1], $x[1] ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Periods without these ones.
	 *
	 * @param array $whole Periods, sorted.
	 * @param array $holes Periods.
	 * @return array Periods, sorted.
	 */
	private static function without( $whole, $holes ) {
		sort( $holes );
		$out = array();
		foreach ( $whole as $w ) {
			foreach ( $holes as $h ) {
				if ( $h[1] < $w[0] || $h[0] > $w[1] ) {
					continue;
				}
				if ( $h[0] - 1 > $w[0] ) {
					$out[] = array( $w[0], $h[0] - 1 );
				}
				$w[0] = $h[1] + 1;
			}
			if ( $w[1] > $w[0] ) {
				$out[] = $w;
			}
		}
		return $out;
	}

	/**
	 * Where does this piece end? In the middle of a pause between two enquiries: each email stays with the nearest one, and
	 * the copies of two plugins stay together.
	 *
	 * @param array $lists See read().
	 * @param array $p     Place and findings. Without a pause this time becomes a gap: what is there is not known.
	 * @return int Unix time. Everything before it is complete.
	 */
	private static function stop( $lists, &$p ) {
		if ( PHP_INT_MAX === self::$to ) {
			return self::$to;
		}
		$times = array( self::$to );
		foreach ( $lists as $list ) {
			foreach ( $list as $e ) {
				if ( $e[0] < self::$to ) {
					$times[] = $e[0];
				}
			}
		}
		rsort( $times );
		$count = count( $times );
		for ( $i = 1; $i < $count; $i++ ) {
			if ( $times[ $i - 1 ] - $times[ $i ] > self::NEAR ) {
				return intdiv( $times[ $i - 1 ] + $times[ $i ], 2 ) + 1;
			}
		}
		$to = self::$to - self::NEAR;
		if ( 1 === $count && $to > $p['from'] ) {
			return $to; // Only emails, no enquiry.
		}
		$to          = max( self::$to, $p['from'] + 1 );
		$p['gaps'][] = array( $to - self::NEAR, $to + self::NEAR );
		return $to;
	}

	/**
	 * Do the records fit to the enquiries? An email of a form failed, so there must be an enquiry at that time. When there is
	 * none, somebody deleted it, or the clock of this record is wrong, whatever the reason. Then the line can belong to
	 * another enquiry of that day, and nothing is known about the time around it.
	 *
	 * Clock or deleted? When more than one of ALONE lines has no enquiry, nobody can rely on this record: all of that period is
	 * not known, and nothing in it is a proof. But one enquiry in the trash must not take the proof away from a hundred others.
	 *
	 * @param array   $p     Place and findings: gaps get the time that is not known.
	 * @param int     $to    End of this piece.
	 * @param array   $lists See read().
	 * @param array[] $bad   Lines of emails that failed, see emails().
	 * @param array[] $good  Lines of emails that went out.
	 * @return array[] Both, without the proofs that are none.
	 */
	private static function fit( &$p, $to, $lists, $bad, $good ) {
		$times = array( self::CF7 => array(), self::DIVI => array() );
		$kinds = array( 'divi_cf_db' => self::DIVI, 'flamingo_inbound' => self::CF7, 'db7_forms' => self::CF7 );
		foreach ( $lists as $from => $list ) {
			foreach ( $list as $e ) {
				$is = 'real' === $from ? (int) $e[5] : ( isset( $kinds[ $from ] ) ? $kinds[ $from ] : 0 );
				foreach ( array_keys( $times ) as $kind ) {
					if ( ! $is || $is & $kind ) {
						$times[ $kind ][] = $e[0];
					}
				}
			}
		}
		$times = array_map(
			static function ( $list ) {
				sort( $list );
				return $list;
			},
			$times
		);
		$count = array(); // Record and period => lines with an enquiry, and lines without one.
		foreach ( $bad as $l ) {
			if ( ! $l[1] || $l[0] > $p['now'] ) {
				continue; // Its enquiry can still be on its way.
			}
			$near = false;
			$day  = false;
			foreach ( $times as $kind => $list ) {
				$near = $near || ( $l[1] & $kind && self::close( $l[0], $list, self::NEAR ) );
				$day  = $day || ( $l[1] & $kind && self::close( $l[0], $list, self::ZONES ) );
			}
			if ( ! $near ) {
				$p['gaps'][] = array( $l[0] - self::ZONES, $l[0] + self::ZONES );
			}
			if ( $day ) {
				// Without an enquiry on that day nothing was saved then. That says nothing about the clock.
				$key           = $l[3] . ' ' . self::within( $p['runs'][ $l[3] ], $l[0] );
				$count[ $key ] = isset( $count[ $key ] ) ? $count[ $key ] : array( 0, 0 );
				++$count[ $key ][ $near ? 0 : 1 ];
			}
		}
		$wrong = array();
		foreach ( $count as $key => $n ) {
			if ( $n[1] * self::ALONE > $n[0] + $n[1] ) {
				$wrong[ $key ]     = true;
				list( $name, $at ) = explode( ' ', $key );
				$p['gaps']         = array_merge( $p['gaps'], $at < 0 ? array() : self::both( array( $p['runs'][ $name ][ $at ] ), array( array( $p['from'], $to ) ) ) );
			}
		}
		$p['gaps'] = self::merge( $p['gaps'] );
		$less      = static function ( $l ) use ( $p, $wrong ) {
			return isset( $wrong[ $l[3] . ' ' . self::within( $p['runs'][ $l[3] ], $l[0] ) ] ) ? array( $l[0], 0, $l[2], $l[3] ) : $l;
		};
		return $wrong ? array( array_map( $less, $bad ), array_map( $less, $good ) ) : array( $bad, $good );
	}

	/**
	 * What can be said about the email of each enquiry?
	 *
	 * FOUND: it failed, and that is proven, see proven(). SENT: the same proof, and the record says that it went out.
	 * UNSURE: an email failed at nearly this time, and it can be this one. More is not known.
	 *
	 * @param array   $all  See enquiries().
	 * @param array[] $bad  Lines of emails that failed, see emails().
	 * @param array[] $good Lines of emails that went out.
	 * @return array Enquiries. known: it was known before.
	 */
	private static function judge( $all, $bad, $good ) {
		$open = array();
		$was  = array( array(), array() );
		foreach ( $all as $i => $e ) {
			$all[ $i ]['known'] = $e['mail'] && self::FOUND !== $e['mail'];
			if ( ! $e['mail'] ) {
				$open[ $i ] = $e['time'];
				continue;
			}
			if ( self::SENT !== $e['mail'] ) {
				$was[0][] = $e;
			}
			if ( self::SENT === $e['mail'] || self::PARTLY === $e['mail'] ) {
				$was[1][] = $e;
			}
		}
		// A line of the record belongs to one enquiry. The ones that are known have theirs already.
		list( $lost, $bad ) = self::proven( $all, $open, self::rest( $bad, $was[0] ) );
		$sent               = self::proven( $all, $open, self::rest( $good, $was[1] ) )[0];
		foreach ( $open as $i => $time ) {
			if ( isset( $lost[ $i ] ) || isset( $sent[ $i ] ) ) {
				$both              = isset( $lost[ $i ], $sent[ $i ] );
				$all[ $i ]['mail'] = $both ? self::UNSURE : ( isset( $lost[ $i ] ) ? self::FOUND : self::SENT );
				unset( $open[ $i ] );
			}
		}
		foreach ( array( 0, self::CF7, self::DIVI ) as $kind ) {
			$mine  = array();
			$lines = array();
			foreach ( $open as $i => $time ) {
				if ( $kind === $all[ $i ]['kind'] ) {
					$mine[ $i ] = $time;
				}
			}
			foreach ( $mine ? $bad : array() as $l ) {
				if ( self::fits( $l, $kind ) ) {
					$lines[] = $l[0];
				}
			}
			// So near: each of them can be the one. Further away: only the nearest one.
			$times = array_values( $mine );
			sort( $times );
			$left = array();
			foreach ( $mine as $i => $time ) {
				if ( self::close( $time, $lines ) ) {
					$all[ $i ]['mail'] = self::UNSURE;
				} else {
					$left[ $i ] = $time;
				}
			}
			$free = array();
			foreach ( $lines as $time ) {
				if ( ! self::close( $time, $times ) ) {
					$free[] = $time;
				}
			}
			$rest = array_values( $left );
			sort( $rest );
			$far = array_flip( self::pairs( $rest, $free ) );
			foreach ( $left as $i => $time ) {
				if ( isset( $far[ $time ] ) ) {
					$all[ $i ]['mail'] = self::UNSURE;
				}
			}
		}
		return $all;
	}

	/**
	 * Which of these are proven to have a line of their own? The record says that the email came from this kind of form, or
	 * that it went to the address of the form. It was at most SURE seconds away, and there is such a line for each enquiry
	 * around it: with one line for two people nobody knows whose it is.
	 *
	 * @param array   $all   Enquiries.
	 * @param int[]   $open  Those that are not known: key => Unix time.
	 * @param array[] $lines Lines, see emails().
	 * @return array[] Keys that are proven => true, and the lines that are left.
	 */
	private static function proven( $all, $open, $lines ) {
		$list = array();
		foreach ( $open as $i => $time ) {
			$list[] = array( $time, 0, $i );
		}
		foreach ( $lines as $j => $l ) {
			if ( $l[1] ) {
				$list[] = array( $l[0], 1, $j );
			}
		}
		sort( $list );
		$out    = array();
		$groups = array();
		$last   = null;
		foreach ( $list as $one ) {
			if ( null === $last || $one[0] - $last > self::SURE ) {
				$groups[] = array( array(), array() );
			}
			$groups[ count( $groups ) - 1 ][ $one[1] ][] = $one[2];
			$last = $one[0];
		}
		foreach ( $groups as $g ) {
			$proof = array();
			foreach ( $g[0] ? $g[1] : array() as $j ) {
				$proof[ $j ] = $lines[ $j ][1];
			}
			// An address that both kinds of forms use: then all of them together need one line each.
			$both = self::CF7 | self::DIVI;
			foreach ( in_array( $both, $proof, true ) ? array( $both ) : array( self::CF7, self::DIVI ) as $kind ) {
				$e = array();
				$l = array();
				foreach ( $g[0] as $i ) {
					if ( $all[ $i ]['kind'] & $kind ) {
						$e[ $i ] = $all[ $i ]['time'];
					}
				}
				foreach ( $proof as $j => $is ) {
					if ( ( $is & $kind ) === $kind ) {
						$l[ $j ] = $lines[ $j ][0];
					}
				}
				if ( $e && count( self::pairs( array_values( $e ), array_values( $l ), self::SURE ) ) === count( $e ) ) {
					$out  += array_fill_keys( array_keys( $e ), true );
					$lines = array_diff_key( $lines, $l );
				}
			}
		}
		return array( $out, $lines );
	}

	/**
	 * The lines without those of enquiries that are known: for each one the nearest line, best one that is proven.
	 *
	 * @param array[] $lines Lines, sorted.
	 * @param array   $known Enquiries.
	 * @return array[] Lines.
	 */
	private static function rest( $lines, $known ) {
		usort(
			$known,
			static function ( $a, $b ) {
				return $a['time'] - $b['time'];
			}
		);
		$first = 0;
		$count = count( $lines );
		$gone  = array();
		foreach ( $known as $e ) {
			while ( $first < $count && $lines[ $first ][0] < $e['time'] - self::NEAR ) {
				++$first;
			}
			$best = null;
			for ( $j = $first; $j < $count && $lines[ $j ][0] <= $e['time'] + self::NEAR; $j++ ) {
				if ( isset( $gone[ $j ] ) || ! self::fits( $lines[ $j ], $e['kind'] ) ) {
					continue;
				}
				$far  = array( $lines[ $j ][1] & $e['kind'] ? 0 : 1, abs( $lines[ $j ][0] - $e['time'] ), $j );
				$best = null === $best ? $far : min( $best, $far );
			}
			if ( $best ) {
				$gone[ $best[2] ] = true;
			}
		}
		return array_values( array_diff_key( $lines, $gone ) );
	}

	/**
	 * Can this line be the email of such a form?
	 *
	 * @param array $line See emails().
	 * @param int   $kind Kind of the form, 0 = not known.
	 * @return bool
	 */
	private static function fits( $line, $kind ) {
		return $line[2] & $kind || ( self::CF7 | self::DIVI ) === $line[2];
	}

	/**
	 * Is there one of these times so near?
	 *
	 * @param int   $time  Unix time.
	 * @param int[] $times Sorted.
	 * @param int   $most  At most so many seconds away.
	 * @return bool
	 */
	private static function close( $time, $times, $most = self::SURE ) {
		$low  = 0;
		$high = count( $times );
		while ( $low < $high ) {
			$mid = intdiv( $low + $high, 2 );
			if ( $times[ $mid ] < $time - $most ) {
				$low = $mid + 1;
			} else {
				$high = $mid;
			}
		}
		return isset( $times[ $low ] ) && $times[ $low ] <= $time + $most;
	}

	/**
	 * What the records of the mail plugins say about this piece of time. The plugin itself can be gone.
	 *
	 * In a time with another time zone the lines of some records say nothing. When the zone is not known, they prove nothing.
	 *
	 * @param array   $forms See forms().
	 * @param array[] $zone  See zone().
	 * @return array[] Emails that failed, and that went out. Each a list of Unix time, the kinds of forms that it is proven to
	 *                 be from, the kinds that it can be from, and the record. Sorted by time.
	 */
	private static function emails( $forms, $zone ) {
		global $wpdb;
		$out = array( array(), array() );
		foreach ( self::RECORDS as $table => $r ) {
			$more = null;
			foreach ( array( $r['bad'], $r['good'] ) as $i => $where ) {
				if ( ! $where || ! self::has( $table ) ) {
					continue;
				}
				if ( null === $more ) {
					// Old versions of these plugins have not all of these columns.
					$has  = (array) $wpdb->get_col( "SHOW COLUMNS FROM `{$wpdb->prefix}$table`" ); // phpcs:ignore WordPress.DB
					$to   = array_intersect( $r['to'], $has );
					$more = $r['code'] ? ( in_array( $r['code'], $has, true ) ? ", SUBSTR( {$r['code']}, 1, 500 )" : ", ''" ) : ', ' . self::to( $to, $forms );
				}
				foreach ( self::rows( $table, 'id', $r['time'][0], $where, $r['time'][1], $more ) as $row ) {
					$is   = $r['code'] ? self::code( (string) $row[2], $forms ) : array( (int) $row[2], self::CF7 | self::DIVI );
					$sure = 'utc' === $r['time'][1] || self::within( $zone['is'], $row[0] ) >= 0;
					if ( $sure || self::within( $zone['not'], $row[0] ) < 0 ) {
						$out[ $i ][] = array( $row[0], $sure ? $is[0] : 0, $is[1], $table );
					}
				}
			}
		}
		sort( $out[0] );
		sort( $out[1] );
		return $out;
	}

	/**
	 * lane 155. Why did the newest emails fail? The words of a mail server can hold addresses, so only the kind of each leaves this
	 * function, see GuardNgin_Maillog::why().
	 *
	 * @param int $since Unix time.
	 * @return array[] The oldest first: time, why (empty = nobody knows), and: 2 = it is proven to be the email of a form to its owner,
	 *                 1 = it can be one, 0 = WordPress itself sent it. And: was the receiver refused, before there was any text?
	 * @throws RuntimeException When the database gives an error.
	 */
	public static function reasons( $since ) {
		global $wpdb;
		$out   = array();
		$forms = null;
		foreach ( self::RECORDS as $table => $r ) {
			if ( ! self::has( $table ) ) {
				continue;
			}
			$has  = (array) $wpdb->get_col( "SHOW COLUMNS FROM `{$wpdb->prefix}$table`" ); // phpcs:ignore WordPress.DB
			$text = self::WORDS[ $table ];
			self::answered();
			if ( ! in_array( $text, $has, true ) ) {
				continue;
			}
			$forms = $forms ? $forms : self::forms();
			$whose = $r['code'] ? ( in_array( $r['code'], $has, true ) ? "SUBSTR( {$r['code']}, 1, 500 )" : "''" ) : self::to( array_intersect( $r['to'], $has ), $forms );
			$rows  = (array) $wpdb->get_results( "SELECT {$r['time'][0]}, SUBSTR( $text, 1, 2000 ), $whose FROM {$wpdb->prefix}$table WHERE {$r['bad']} ORDER BY id DESC LIMIT " . self::NEWEST, ARRAY_N ); // phpcs:ignore WordPress.DB
			self::answered();
			foreach ( $rows as $row ) {
				$time = self::when( $row[0], $r['time'][1] );
				if ( $time >= $since ) {
					$is    = $r['code'] ? self::code( (string) $row[2], $forms ) : array( (int) $row[2], 1 );
					$out[] = array( $time, GuardNgin_Maillog::why( $row[1] ), $is[0] ? 2 : ( $is[1] ? 1 : 0 ), /* lane mailbox-again */ GuardNgin_Mail_Ask::at_receiver( $row[1] ) );
				}
			}
		}
		sort( $out );
		return $out;
	}

	/**
	 * lane 155. First letter and domain of every address that a form of this website sends to.
	 *
	 * @return string[] See GuardNgin_Maillog::mask().
	 */
	public static function masks() {
		return array_values( array_unique( array_filter( array_map( array( 'GuardNgin_Maillog', 'mask' ), self::addresses() ) ) ) );
	}

	/**
	 * lane mailbox-again. The addresses themselves. Only to ask the mail server, never to keep or to show them.
	 *
	 * @return string[]
	 */
	public static function addresses() {
		$forms = self::forms();
		return array_merge( $forms[ self::CF7 ], $forms[ self::DIVI ] );
	}

	/**
	 * A question for the database: did this email go to the address of a form? Only the answer is read, never an address.
	 *
	 * @param string[] $columns Columns with addresses.
	 * @param array    $forms   See forms().
	 * @return string SQL: the kinds of forms.
	 */
	private static function to( $columns, $forms ) {
		global $wpdb;
		$out = array( '0' );
		foreach ( array( self::CF7, self::DIVI ) as $kind ) {
			$like = array();
			foreach ( $columns as $column ) {
				// A whole address: "client@..." is not "myclient@...".
				$text = "CONCAT( ' ', REPLACE( REPLACE( REPLACE( REPLACE( `$column`, '<', ' ' ), '>', ' ' ), ',', ' ' ), '\"', ' ' ), ' ' )";
				foreach ( $forms[ $kind ] as $address ) {
					$like[] = "$text LIKE '% " . esc_sql( $wpdb->esc_like( $address ) ) . " %'";
				}
			}
			if ( $like ) {
				$out[] = 'CASE WHEN ' . implode( ' OR ', $like ) . " THEN $kind ELSE 0 END";
			}
		}
		return implode( ' + ', $out );
	}

	/**
	 * Which form sent this email? The mail plugin wrote down which file did it.
	 *
	 * @param string $text  Beginning of its JSON.
	 * @param array  $forms See forms().
	 * @return int[] The kinds that it is proven to be from, and the kinds that it can be from.
	 */
	private static function code( $text, $forms ) {
		$file = preg_match( '~^\{"file":"([^"]+)"~', $text, $m ) ? str_replace( array( '\\/', '\\\\' ), '/', $m[1] ) : '';
		if ( preg_match( '~/contact-form-7/includes/mail\.php$~', $file ) ) {
			// With a second email to the visitor nobody knows which one of the two it was.
			return array( $forms['one'] ? self::CF7 : 0, self::CF7 );
		}
		if ( preg_match( '~/includes/builder(-5)?/.*ContactForm\w*\.php$~', $file ) ) {
			return array( self::DIVI, self::DIVI );
		}
		// WordPress itself: news about updates, a new password. Everything else can be an extra for the forms.
		return array( 0, preg_match( '~/wp-(admin|includes)/~', $file ) ? 0 : self::CF7 | self::DIVI );
	}

	/**
	 * To whom do the forms of this website send? In the settings of today: nobody keeps the ones from before.
	 *
	 * @return array CF7, DIVI: addresses, empty when one of the forms does not say it. one: does each form of Contact Form 7
	 *               send one email only?
	 */
	private static function forms() {
		global $wpdb;
		$out  = array( self::CF7 => array(), self::DIVI => array(), 'one' => true );
		$find = array(
			self::CF7  => "SELECT ID FROM $wpdb->posts WHERE post_type = 'wpcf7_contact_form' LIMIT 201",
			self::DIVI => "SELECT ID FROM $wpdb->posts WHERE post_type <> 'revision' AND ( post_content LIKE '%[et\_pb\_contact\_form %' OR post_content LIKE '%wp:divi/contact-form %' ) LIMIT 201",
		);
		foreach ( $find as $kind => $question ) {
			$ids = (array) $wpdb->get_col( $question ); // phpcs:ignore WordPress.DB
			self::answered();
			$all = array();
			if ( ! $ids && self::CF7 === $kind ) {
				$out['one'] = false; // The forms were deleted, and nobody knows how they were.
			}
			foreach ( $ids as $id ) {
				if ( self::DIVI === $kind ) {
					$to = GuardNgin_Vault::receivers( $wpdb->get_var( "SELECT post_content FROM $wpdb->posts WHERE ID = " . (int) $id ) ); // phpcs:ignore WordPress.DB
				} else {
					$mail       = self::unpack( $wpdb->get_var( "SELECT meta_value FROM $wpdb->postmeta WHERE meta_key = '_mail' AND post_id = " . (int) $id ) ); // phpcs:ignore WordPress.DB
					$second     = self::unpack( $wpdb->get_var( "SELECT meta_value FROM $wpdb->postmeta WHERE meta_key = '_mail_2' AND post_id = " . (int) $id ) ); // phpcs:ignore WordPress.DB
					$out['one'] = $out['one'] && empty( $second['active'] ) && ! has_filter( 'wpcf7_additional_mail' );
					$to         = GuardNgin_Vault::to( str_replace( '[_site_admin_email]', (string) get_option( 'admin_email' ), isset( $mail['recipient'] ) ? (string) $mail['recipient'] : '' ) );
				}
				self::answered();
				$all[] = $to;
			}
			if ( $all && ! in_array( array(), $all, true ) && count( $all ) < 201 ) {
				$out[ $kind ] = array_values( array_unique( array_merge( ...$all ) ) );
			}
		}
		return $out;
	}

	/**
	 * The saved enquiries of this piece of time, as the plugins keep them.
	 *
	 * @return array[] real, spam: Form Vault, see GuardNgin_Vault_Link::enquiries(). The others by table: Unix time, number, and
	 *                 1 when only the time of the website is known. trash: deleted, but still there.
	 */
	private static function read() {
		$rows  = static function ( ...$question ) {
			return self::rows( ...$question );
		};
		$posts = static function ( $which ) {
			// WordPress keeps both times. The one in UTC is right also when the time zone was changed later, but it can be empty.
			$out = array_merge(
				self::rows( 'posts', 'ID', 'post_date_gmt', "$which AND post_date_gmt > '1971-01-01 00:00:00'", 'utc', ', 0' ),
				self::rows( 'posts', 'ID', 'post_date', "$which AND post_date_gmt <= '1971-01-01 00:00:00'", 'local', ', 1' )
			);
			sort( $out );
			return $out;
		};
		return array(
			'real'             => GuardNgin_Vault_Link::enquiries( $rows, true ),
			'spam'             => GuardNgin_Vault_Link::enquiries( $rows, false ),
			'divi_cf_db'       => $posts( "post_type = 'divi_cf_db' AND post_status NOT IN ( 'trash', 'auto-draft' )" ),
			'flamingo_inbound' => $posts( "post_type = 'flamingo_inbound' AND post_status = 'publish'" ),
			'db7_forms'        => self::rows( 'db7_forms', 'form_id', 'form_date', '1 = 1', 'local', ', 1' ),
			'trash'            => $posts( "post_type IN ( 'divi_cf_db', 'flamingo_inbound' ) AND post_status NOT IN ( 'publish', 'auto-draft' )" ),
		);
	}

	/**
	 * The enquiries, each one once. Two different people are never one, whatever the time: only the same texts are.
	 *
	 * @param array[] $lists  See read().
	 * @param int[]   $partly Numbers in Form Vault: one of their emails failed, another one went out.
	 * @return array List of time, row (table and number), mail (what Form Vault knows about its email), kind (of the form),
	 *               here (only the time of the website was known, and it was changed into this one with the zone of today).
	 *               Form Vault is the first, so that its own times are kept.
	 */
	private static function enquiries( $lists, $partly ) {
		$from = GuardNgin_Vault_Link::TABLE;
		$all  = array();
		foreach ( $lists['real'] as $r ) {
			$mail  = ! $r[3] && in_array( $r[1], $partly, true ) ? self::PARTLY : (int) $r[3];
			$all[] = array( 'time' => $r[0], 'row' => "$from $r[1]", 'mail' => $mail, 'old' => (int) $r[2], 'real' => ! (int) $r[4], 'kind' => (int) $r[5], 'here' => 2 === (int) $r[2] );
		}
		// Spam and tests are no enquiries, and another plugin can have the same ones.
		foreach ( $lists['spam'] as $r ) {
			$all[] = array( 'time' => $r[0], 'row' => "$from $r[1]", 'mail' => 0, 'old' => (int) $r[2], 'real' => false, 'kind' => 0, 'here' => false );
		}
		$old = static function ( $e ) {
			return $e['old'] && $e['real'];
		};
		// From "Divi Contact Form DB" only: somebody else can have used another form in the same second.
		$moved = array_count_values( array_column( array_filter( $all, static function ( $e ) {
			return 1 === $e['old'];
		} ), 'time' ) );
		$all   = array_replace( $all, self::twice( array_filter( $all, $old ) ) );
		foreach ( array( 'divi_cf_db', 'flamingo_inbound', 'db7_forms' ) as $from ) {
			$new = array();
			foreach ( $lists[ $from ] as $r ) {
				if ( 'divi_cf_db' === $from && ! empty( $moved[ $r[0] ] ) ) {
					--$moved[ $r[0] ]; // Form Vault has this one from here, with the same time.
					continue;
				}
				$new[] = array( 'time' => $r[0], 'row' => "$from $r[1]", 'mail' => 0, 'old' => (int) ( 'divi_cf_db' === $from ), 'real' => true, 'kind' => 'divi_cf_db' === $from ? self::DIVI : self::CF7, 'here' => (bool) (int) $r[2] );
			}
			$all = self::together( $all, 'divi_cf_db' === $from ? array_filter( self::twice( $new ), $old ) : $new );
		}
		return array_filter(
			$all,
			static function ( $e ) {
				return $e['real'];
			}
		);
	}

	/**
	 * The second copies of the old plugin: the same texts within TWICE seconds.
	 *
	 * @param array $all Enquiries of the old plugin, sorted by time.
	 * @return array The same, the second copies with real = false.
	 */
	private static function twice( $all ) {
		$near = array();
		$last = null;
		foreach ( $all as $i => $e ) {
			if ( null !== $last && $e['time'] - $all[ $last ]['time'] <= self::TWICE ) {
				$near[ $last ] = $all[ $last ];
				$near[ $i ]    = $e;
			}
			$last = $i;
		}
		$texts = self::texts( $near );
		$first = array(); // First copies of the last seconds.
		foreach ( $near as $i => $e ) {
			foreach ( $first as $k => $j ) {
				if ( $e['time'] - $all[ $j ]['time'] > self::TWICE ) {
					unset( $first[ $k ] );
				} elseif ( '' !== $texts[ $e['row'] ] && $texts[ $e['row'] ] === $texts[ $all[ $j ]['row'] ] ) {
					$all[ $j ]['mail'] = max( $all[ $j ]['mail'], $e['mail'] );
					$all[ $i ]['real'] = false;
					continue 2;
				}
			}
			$first[] = $i;
		}
		return $all;
	}

	/**
	 * Add the enquiries of another plugin. One that is there already is not added: the same texts, and the times are near.
	 *
	 * @param array $all Enquiries.
	 * @param array $new Enquiries of the other plugin, sorted by time.
	 * @return array Enquiries.
	 */
	private static function together( $all, $new ) {
		$at = array();
		foreach ( $all as $i => $e ) {
			$at[ intdiv( $e['time'], self::NEAR ) ][] = $i;
		}
		$who  = array();
		$read = array();
		foreach ( $new as $n => $e ) {
			$who[ $n ] = array();
			$part      = intdiv( $e['time'], self::NEAR );
			for ( $k = $part - 1; $k <= $part + 1; $k++ ) {
				foreach ( isset( $at[ $k ] ) ? $at[ $k ] : array() as $i ) {
					$who[ $n ][ $i ] = abs( $all[ $i ]['time'] - $e['time'] );
				}
			}
			asort( $who[ $n ] );
			$who[ $n ] = array_keys( array_slice( $who[ $n ], 0, 100, true ) ); // Hundreds of robots in one minute must not take for ever.
			foreach ( $who[ $n ] as $i ) {
				$read[ $all[ $i ]['row'] ] = $all[ $i ];
				$read[ $e['row'] ]         = $e;
			}
		}
		$texts = self::texts( $read );
		$taken = array();
		foreach ( $new as $n => $e ) {
			foreach ( $who[ $n ] as $i ) {
				if ( ! isset( $taken[ $i ] ) && abs( $all[ $i ]['time'] - $e['time'] ) <= self::NEAR && self::alike( $texts[ $all[ $i ]['row'] ], $texts[ $e['row'] ] ) ) {
					$taken[ $i ] = true;
					continue 2;
				}
			}
			$all[] = $e;
		}
		return $all;
	}

	/**
	 * The same enquiry in two plugins? One can save more than the other, a box that was ticked for example. In doubt they
	 * are two: showing one twice is better than hiding somebody.
	 *
	 * @param string $a See texts().
	 * @param string $b See texts().
	 * @return bool
	 */
	private static function alike( $a, $b ) {
		if ( '' === $a || '' === $b || $a === $b ) {
			return '' !== $a && $a === $b;
		}
		$a = str_split( $a, 8 );
		$b = str_split( $b, 8 );
		return min( count( $a ), count( $b ) ) > 1 && ( ! array_diff( $a, $b ) || ! array_diff( $b, $a ) );
	}

	/**
	 * What people wrote, only to compare: 8 bytes of a checksum for each text. It stays in the memory of this request. The
	 * texts themselves go nowhere, and nothing of this is ever saved or shown.
	 *
	 * @param array $list Enquiries.
	 * @return string[] Row => checksums, sorted, one after the other. Empty = nothing could be read.
	 * @throws RuntimeException When the database gives an error.
	 */
	private static function texts( $list ) {
		global $wpdb;
		$ask = array(
			GuardNgin_Vault_Link::TABLE => GuardNgin_Vault_Link::texts(),
			'db7_forms'                 => "SELECT form_id, form_value FROM {$wpdb->prefix}db7_forms WHERE form_id IN ",
			'divi_cf_db'                => "SELECT post_id, meta_value FROM $wpdb->postmeta WHERE meta_key = 'sb_divi_cfd' AND post_id IN ",
			'flamingo_inbound'          => "SELECT post_id, meta_value FROM $wpdb->postmeta WHERE meta_key LIKE '\_field\_%' AND post_id IN ",
		);
		$ids = array();
		$out = array();
		foreach ( $list as $e ) {
			list( $from, $id ) = explode( ' ', $e['row'] );
			$ids[ $from ][]    = (int) $id;
			$out[ $e['row'] ]  = '';
		}
		foreach ( $ids as $from => $some ) {
			foreach ( array_chunk( $some, 200 ) as $piece ) {
				$rows = $wpdb->get_results( $ask[ $from ] . '( ' . implode( ', ', $piece ) . ' )', ARRAY_N ); // phpcs:ignore WordPress.DB
				self::answered();
				$got = array();
				foreach ( (array) $rows as $r ) {
					$got[ "$from $r[0]" ][] = $r[1];
				}
				foreach ( $got as $row => $values ) {
					$sums = array();
					foreach ( self::words( $from, $values ) as $text ) {
						// Boxes that were ticked are a list.
						$list = array();
						foreach ( new RecursiveIteratorIterator( new RecursiveArrayIterator( (array) $text ) ) as $one ) {
							if ( is_scalar( $one ) && '' !== (string) $one ) {
								$list[] = (string) $one;
							}
						}
						// The same cleaning as in Form Vault: it saved them clean. CFDB7 writes a quotation mark as &quot;.
						$text = html_entity_decode( sanitize_textarea_field( implode( ', ', $list ) ), ENT_QUOTES, 'UTF-8' );
						$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
						// "-" is what the old plugin wrote for an empty field. Contact Form 7 gives a checksum for a file.
						if ( '' !== $text && '-' !== $text && ! preg_match( '~^[a-f0-9]{64}( [a-f0-9]{64})*$~D', $text ) ) {
							$sums[] = substr( md5( $text, true ), 0, 8 );
						}
					}
					$sums = array_unique( $sums );
					sort( $sums );
					$out[ $row ] = implode( '', $sums );
				}
			}
		}
		return $out;
	}

	/**
	 * The texts of the fields of one enquiry.
	 *
	 * @param string $from   Where it is from.
	 * @param array  $values What the database has.
	 * @return array Texts, or lists of texts.
	 */
	private static function words( $from, $values ) {
		$out = array();
		if ( 'flamingo_inbound' === $from ) {
			foreach ( $values as $v ) {
				$list  = self::unpack( $v );
				$out[] = $list ? $list : $v;
			}
			return $out;
		}
		$all = self::unpack( $values[0] );
		if ( 'divi_cf_db' !== $from ) {
			foreach ( $all as $key => $v ) {
				// What Form Vault and CFDB7 write themselves.
				if ( '_' !== substr( (string) $key, 0, 1 ) && false === strpos( (string) $key, 'cfdb7_' ) ) {
					$out[] = $v;
				}
			}
			return $out;
		}
		foreach ( self::unpack( isset( $all['data'] ) ? $all['data'] : '' ) as $v ) {
			$out[] = is_array( $v ) && array_key_exists( 'value', $v ) ? $v['value'] : $v;
		}
		foreach ( $out ? array() : self::unpack( isset( $all['post'] ) ? $all['post'] : '' ) as $key => $v ) {
			// Its list is empty when the name of a field has a quotation mark in it.
			if ( preg_match( '~^et_pb_contact_(?!et_number_|captcha_|email_fields_|email_hidden_fields_).+_\d+$~', (string) $key ) ) {
				$out[] = $v;
			}
		}
		return $out ? $out : $values;
	}

	/**
	 * A list that a plugin saved: a list of PHP (never with objects) or JSON, also with slashes.
	 *
	 * @param mixed $v Value.
	 * @return array Empty = no list.
	 */
	private static function unpack( $v ) {
		if ( is_string( $v ) ) {
			$text = trim( $v );
			$v    = null;
			if ( preg_match( '~^a:\d+:\{~', $text ) ) {
				$v = @unserialize( $text, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions
			} elseif ( preg_match( '~^[\[{]~', $text ) ) {
				$v = json_decode( $text, true );
				$v = is_array( $v ) ? $v : json_decode( stripslashes( $text ), true );
			}
		}
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Is there such a table?
	 *
	 * @param string $table Table without the prefix.
	 * @return bool
	 * @throws RuntimeException When the database gives an error.
	 */
	private static function has( $table ) {
		global $wpdb;
		$name = 'posts' === $table ? $wpdb->posts : $wpdb->prefix . $table;
		$is   = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ); // phpcs:ignore WordPress.DB
		self::answered();
		return $is;
	}

	/**
	 * Read the lines of this piece of time, at most PIECE. When there are more, self::$to moves back to the last one that
	 * was read.
	 *
	 * @param string $table  Table without the prefix.
	 * @param string $id     Column with the number.
	 * @param string $column Column with the time.
	 * @param string $where  Fixed text of this class.
	 * @param string $kind   See when().
	 * @param string $more   More columns, text of this class.
	 * @return array List of Unix time, number and the other columns, sorted.
	 * @throws RuntimeException When the database gives an error: no answer is not "none".
	 */
	private static function rows( $table, $id, $column, $where, $kind, $more = '' ) {
		global $wpdb;
		if ( ! self::has( $table ) ) {
			return array();
		}
		if ( self::$from ) {
			$at     = 'utc' === $kind ? gmdate( 'Y-m-d H:i:s', self::$from ) : wp_date( 'Y-m-d H:i:s', self::$from );
			$where .= " AND $column >= " . ( 'moved' === $kind ? (int) strtotime( $at . ' UTC' ) : "'$at'" );
		}
		$name = 'posts' === $table ? $wpdb->posts : $wpdb->prefix . $table;
		$rows = (array) $wpdb->get_results( "SELECT $column, $id$more FROM $name WHERE $where ORDER BY $column, $id LIMIT " . self::PIECE, ARRAY_N ); // phpcs:ignore WordPress.DB
		self::answered();
		$out  = array();
		$last = 0;
		foreach ( $rows as $r ) {
			$r[0] = self::when( $r[0], $kind );
			$r[1] = (int) $r[1];
			$last = max( $last, $r[0] );
			if ( $r[0] && $r[0] >= self::$from ) {
				$out[] = $r;
			}
		}
		if ( count( $rows ) >= self::PIECE ) {
			self::$to = min( self::$to, $last );
		}
		sort( $out );
		return $out;
	}

	/**
	 * No answer of the database is not the same as "none".
	 *
	 * @throws RuntimeException When it gives an error.
	 */
	private static function answered() {
		global $wpdb;
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'The database did not answer a question about old emails.' );
		}
	}

	/**
	 * A time of a table as Unix time.
	 *
	 * @param string $t    Value.
	 * @param string $kind utc, local (time of the website), moved (Unix time plus the time zone).
	 * @return int 0 = no time.
	 */
	private static function when( $t, $kind ) {
		$t = 'moved' === $kind ? gmdate( 'Y-m-d H:i:s', (int) $t ) : (string) $t;
		return max( 0, (int) strtotime( ( 'utc' === $kind ? $t : get_gmt_from_date( $t ) ) . ' UTC' ) );
	}

	/**
	 * Which of these have a partner, each partner for one only? The nearest ones first: two enquiries within a minute must
	 * not get the email of each other.
	 *
	 * @param int[] $a    Times, sorted.
	 * @param int[] $b    Times, sorted.
	 * @param int   $most At most so many seconds apart.
	 * @return int[] Those of $a with a partner.
	 */
	private static function pairs( $a, $b, $most = self::NEAR ) {
		$with = array();
		foreach ( array( self::SURE, 45, self::NEAR ) as $near ) {
			if ( $near > $most ) {
				break;
			}
			$alone = array( array(), array() );
			$j     = 0;
			foreach ( $a as $time ) {
				while ( isset( $b[ $j ] ) && $b[ $j ] < $time - $near ) {
					$alone[1][] = $b[ $j++ ];
				}
				if ( isset( $b[ $j ] ) && $b[ $j ] <= $time + $near ) {
					$with[] = $time;
					++$j;
				} else {
					$alone[0][] = $time;
				}
			}
			$b = array_merge( $alone[1], array_slice( $b, $j ) );
			$a = $alone[0];
		}
		return $with;
	}
}
