<?php
/**
 * The page History: places at the left, filters on top, lines under days.
 *
 * It only reads what is there already: the events, the log of the fixes, the rounds of the checks and the list of the emails.
 * What belongs together is one line: all points of one check, the updates of one plugin in a day, plugins that were deleted
 * in the same minutes. First there are only times and numbers. The words are made for the lines that are on the page.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once GUARDNGIN_DIR . 'includes/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-works.php'; // lane clean-progress
require_once __DIR__ . '/class-guardngin-activity-page.php'; // lane activity

/**
 * Class GuardNgin_History
 */
class GuardNgin_History {

	/** First layer, at the left. "Everything" is without the emails and without the Activity log: a plugin that a person switches on is in "Website changes" already. */
	const PLACES = array( 'all' => 'Everything', 'fixes' => 'Fixes', 'changes' => 'Website changes', /* lane activity */ 'activity' => 'Activity log', 'checks' => 'Checks', 'emails' => 'Emails' );

	/** The same on a phone, where all places stand in one line. */
	const SHORT = array( 'changes' => 'Changes', /* lane activity */ 'activity' => 'Activity' );

	/** Second layer, on top. */
	const KINDS = array(
		'all'     => array(),
		'fixes'   => array( 'done' => 'Done', 'failed' => 'Did not work', 'undone' => 'Taken back' ),
		'changes' => array( 'updates' => 'Updates', 'plugins' => 'Plugins', 'people' => 'People', 'files' => 'Files' ),
		'activity' => GuardNgin_Activity_Page::KINDS, // lane activity
		'checks'  => array( 'found' => 'New points', 'solved' => 'Only solved' ),
		'emails'  => array( 'sent' => 'Sent', 'bad' => 'Not sent' ),
	);

	/** How far back. The first one is for an address without it. */
	const TIMES = array( '7' => 'Last 7 days', '30' => 'Last 30 days', 'all' => 'All' );

	/** lane 161-clear: so long a change over many requests can take, in seconds. */
	const LONG = 43200;

	/** So many lines at once, and never more than that on one page. */
	const STEP = 20;
	const MOST = 1000;

	/** Lane less-notices: small clean-ups without Undo that GuardNgin repeats: one of them, several. See tidied(). */
	const SMALL = array( 'old-downloads' => array( '%d old download', '%d old downloads' ), 'expired-transients' => array( '%d expired entry', '%d expired entries' ), 'empty-temp-files' => array( '%d empty file', '%d empty files' ), 'rocket-bloat' => array( 'the cache', 'the cache, %d times' ) );

	/** What happened within these seconds after each other belongs together. */
	const NEAR = 300;

	/** Kind of an event => filter. The others are only under "All". */
	const CHANGES = array( 'update' => 'updates', 'plugin' => 'plugins', 'user' => 'people', 'login' => 'people', 'file' => 'files' );

	/** What a change is about: its id or its kind => drawing. The plug is only for plugins and designs. */
	const DRAWINGS = array( 'watch-address' => 'content', 'redirect-slug' => 'content', 'redirect-gone' => 'content', 'redirect-off' => 'content', 'redirect-on' => 'content', 'redirect-changed' => 'content', 'watch-site-email' => 'maillog', 'core' => 'updates', 'update' => 'changes', 'plugin' => 'changes', 'user' => 'person', 'login' => 'person', 'file' => 'files', 'guard' => 'security' );

	/** What happened to a plugin. */
	const PLUGINS = array( 'watch-plugin-installed' => 'installed', 'watch-plugin-on' => 'switched on', 'watch-plugin-off' => 'switched off', 'watch-plugin-deleted' => 'deleted' );

	/**
	 * Names of plugins that an event knows, for the events that have only the folder.
	 *
	 * @var array
	 */
	private static $names = array();

	/** The page. */
	public static function show() {
		$at    = self::asked( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only which lines are shown.
		$since = 'all' === $at['time'] ? 0 : time() - (int) $at['time'] * DAY_IN_SECONDS;
		$lists = self::lists( $since );
		$lines = $lists[ $at['place'] ];
		if ( '' !== $at['kind'] ) {
			$lines = array_values( wp_list_filter( $lines, array( 'kind' => $at['kind'] ) ) );
		}
		// lane activity: only its own page reads the table. The others have the number.
		if ( 'activity' === $at['place'] ) {
			$lines = self::activity( $since, $at['kind'], $at['who'], $at['before'] );
		}
		$side  = array();
		foreach ( self::PLACES as $place => $name ) {
			$side[] = array( 'url' => self::url( array( 'place' => $place, 'time' => $at['time'] ) ), 'icon' => self::icon( $place ), 'name' => $name, 'short' => isset( self::SHORT[ $place ] ) ? self::SHORT[ $place ] : '', 'on' => $place === $at['place'], 'count' => /* lane activity */ 'activity' === $place ? GuardNgin_Activities::count( $since ) : count( $lists[ $place ] ) );
		}
		echo '<h1 class="screen-reader-text">History</h1><div class="gn-places gn-hist">' . GuardNgin_UI::side( 'History', $side ) . '<div>' . self::top( $at ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped there.
		$day = '';
		foreach ( array_slice( $lines, 0, $at['show'] ) as $n => $line ) {
			if ( self::day( $line['time'] ) !== $day ) {
				echo '' === $day ? '' : '</div></section>';
				$day = self::day( $line['time'] );
				echo '<section class="gn-day"><h3>' . esc_html( self::day_name( $line['time'] ) ) . '</h3><div class="gn-card gn-list">';
			}
			echo self::row( $line, $at, $n === $at['show'] - self::STEP && $n > 0 ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where it is made.
		}
		echo '' === $day ? '<div class="gn-card gn-empty"><p>' . ( 'all' === $at['time'] ? 'Nothing here.' : 'Nothing here in the last ' . (int) $at['time'] . ' days.' ) . '</p></div>' : '</div></section>';
		$older = self::older( $at, count( $lines ), $since );
		echo $older ? '<div class="gn-older"><a class="gn-btn" href="' . esc_url( $older ) . '#gn-older">Show older</a></div>' : '';
		echo 'emails' === $at['place'] ? '<p class="gn-note">GuardNgin keeps the last ' . (int) GuardNgin_Maillog::MAX . ' emails for ' . (int) GuardNgin_Maillog::DAYS . ' days, and never the text. Of an address it shows only the first letter and the domain.</p>' : '';
		echo 'activity' === $at['place'] ? '<p class="gn-note">' . esc_html( GuardNgin_Activity_Page::note() ) . '</p>' : ''; // lane activity
		echo '</div></div>';
	}

	/**
	 * What the address asks for. Everything else counts as not said.
	 *
	 * @param array $get $_GET.
	 * @return array place, kind, time, show, who, before.
	 */
	private static function asked( $get ) {
		$say   = static function ( $name ) use ( $get ) {
			return isset( $get[ $name ] ) && is_scalar( $get[ $name ] ) ? sanitize_key( $get[ $name ] ) : '';
		};
		$place = isset( self::PLACES[ $say( 'place' ) ] ) ? $say( 'place' ) : 'all';
		return array(
			'place' => $place,
			'kind'  => isset( self::KINDS[ $place ][ $say( 'kind' ) ] ) ? $say( 'kind' ) : '',
			'time'  => isset( self::TIMES[ $say( 'time' ) ] ) ? $say( 'time' ) : '7',
			'show'  => min( self::MOST, max( self::STEP, (int) $say( 'show' ) ) ),
			// lane activity: whose work, and only until this time.
			'who'    => 'activity' === $place && isset( GuardNgin_Activity_Page::WHO[ $say( 'who' ) ] ) ? $say( 'who' ) : '',
			'before' => 'activity' === $place ? max( 0, (int) $say( 'before' ) ) : 0,
		);
	}

	/**
	 * Address of a part of History. What is as in a new visit is not in it.
	 *
	 * @param array $at place, kind, time, show, who, before.
	 * @return string
	 */
	private static function url( $at ) {
		$url = GuardNgin_UI::url( 'history' );
		foreach ( array( 'place' => 'all', 'kind' => '', 'time' => '7', 'show' => self::STEP, /* lane activity */ 'who' => '', 'before' => 0 ) as $name => $usual ) {
			$url .= isset( $at[ $name ] ) && $usual !== $at[ $name ] ? '&' . $name . '=' . $at[ $name ] : '';
		}
		return $url;
	}

	/**
	 * Where "Show older" leads: more lines, or further back.
	 *
	 * @param array $at    See asked().
	 * @param int   $count All lines of this choice.
	 * @param int   $since Only from this time on.
	 * @return string Address. Empty when there is nothing older.
	 */
	private static function older( $at, $count, $since ) {
		if ( $count > $at['show'] ) {
			return $at['show'] < self::MOST ? self::url( array( 'show' => $at['show'] + self::STEP ) + $at ) : '';
		}
		// lane activity: the next part of the table, or further back.
		if ( 'activity' === $at['place'] ) {
			if ( GuardNgin_Activity_Page::$more ) {
				return self::url( array( 'before' => GuardNgin_Activity_Page::$more, 'show' => self::STEP ) + $at );
			}
			return $since && GuardNgin_Activities::has_older( $since, GuardNgin_Activity_Page::acts( $at['kind'] ), $at['who'] ) ? self::url( array( 'time' => '7' === $at['time'] ? '30' : 'all' ) + $at ) : '';
		}
		$first = array( 'fixes' => GuardNgin_Fix_Log::LOG, 'changes' => GuardNgin_Events::OPTION, 'checks' => GuardNgin_Runner::HISTORY, 'emails' => GuardNgin_Maillog::OPTION );
		foreach ( $since ? ( isset( $first[ $at['place'] ] ) ? array( $first[ $at['place'] ] ) : array_slice( $first, 0, 3 ) ) : array() as $option ) {
			$list = get_option( $option, array() );
			$one  = is_array( $list ) ? reset( $list ) : false;
			if ( $one && $one['time'] < $since ) {
				return self::url( array( 'time' => '7' === $at['time'] ? '30' : 'all' ) + $at );
			}
		}
		return '';
	}

	/**
	 * The filters, and how far back.
	 *
	 * @param array $at See asked().
	 * @return string HTML, escaped.
	 */
	private static function top( $at ) {
		$html = '<h2' . ( self::KINDS[ $at['place'] ] ? ' class="screen-reader-text"' : '' ) . '>' . esc_html( self::PLACES[ $at['place'] ] ) . '</h2>';
		foreach ( self::KINDS[ $at['place'] ] ? array( '' => 'All' ) + self::KINDS[ $at['place'] ] : array() as $kind => $name ) {
			$html .= '<a class="gn-chip" href="' . esc_url( self::url( array( 'place' => $at['place'], 'kind' => $kind, 'time' => $at['time'], 'who' => $at['who'] ) ) ) . '"' . ( $kind === $at['kind'] ? ' aria-current="true"' : '' ) . '>' . esc_html( $name ) . '</a>';
		}
		$html .= '<form class="gn-when" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
		foreach ( array( 'page' => GuardNgin_UI::MENU, 'tab' => 'history', 'place' => 'all' === $at['place'] ? '' : $at['place'], 'kind' => $at['kind'] ) as $name => $value ) {
			$html .= '' === $value ? '' : '<input type="hidden" name="' . $name . '" value="' . esc_attr( $value ) . '">';
		}
		// lane activity
		if ( 'activity' === $at['place'] ) {
			$html .= '<select name="who" aria-label="Who">';
			foreach ( GuardNgin_Activity_Page::WHO as $who => $name ) {
				$html .= '<option value="' . $who . '"' . ( $who === $at['who'] ? ' selected' : '' ) . '>' . esc_html( $name ) . '</option>';
			}
			$html .= '</select>';
		}
		$html .= '<select name="time" aria-label="How far back">';
		foreach ( self::TIMES as $time => $name ) {
			$html .= '<option value="' . $time . '"' . ( (string) $time === $at['time'] ? ' selected' : '' ) . '>' . esc_html( $name ) . '</option>';
		}
		return '<div class="gn-top-line">' . $html . '</select><noscript><button type="submit" class="gn-btn gn-small">Show</button></noscript></form></div>';
	}

	/**
	 * All lines of every place, newest first. Without words: time, place, kind, what makes the words, and its data.
	 *
	 * @param int $since Only from this time on.
	 * @return array Place => lines.
	 */
	private static function lists( $since ) {
		$events      = GuardNgin_Events::all( $since, 0 );
		$log         = GuardNgin_Fix_Log::log();
		self::$names = self::names( $events );
		$points      = array();
		$changes     = array();
		$fixes       = array();
		foreach ( $events as $e ) {
			if ( 'fix' === $e['type'] ) {
				$fixes[] = $e;
			} elseif ( in_array( $e['type'], array( 'problem', 'solved' ), true ) && 0 !== strpos( $e['id'], 'watch-' ) ) {
				$points[] = $e;
			} elseif ( 'known-admin' !== $e['id'] || 'urgent' === $e['status'] || ! self::in_log( $e, $log, $since ) ) {
				// To confirm a person is a fix too, with Undo. So it stands there.
				$changes[] = $e;
			}
		}
		$done       = self::fixes( $fixes, $events, $log, $since );
		$out        = array(
			'fixes'   => self::tidied( self::once( $done ) ), // lane less-notices: small clean-ups of a day are one line.
			'changes' => self::changes( self::others( $changes, $done ) ), // lane 161-clear
			'checks'  => self::checks( $points, $since ),
			'emails'  => self::emails( $since ),
			'activity' => array(), // lane activity: see show().
		);
		$out['all'] = array_merge( $out['fixes'], $out['changes'], $out['checks'] );
		foreach ( $out as $place => $lines ) {
			$n = 0;
			foreach ( $lines as $k => $line ) {
				$lines[ $k ]['n'] = ++$n; // What is from the same second stays in its order, also in PHP 7.
			}
			usort(
				$lines,
				static function ( $a, $b ) {
					return $a['time'] === $b['time'] ? $a['n'] - $b['n'] : $b['time'] - $a['time'];
				}
			);
			$out[ $place ] = $lines;
		}
		return $out;
	}

	/**
	 * A line.
	 *
	 * @param int    $time  Unix time.
	 * @param string $place Place.
	 * @param string $kind  Filter, may be empty.
	 * @param string $as    Name of the function that makes its words.
	 * @param array  $data  What that function gets.
	 * @return array
	 */
	private static function line( $time, $place, $kind, $as, $data ) {
		return array( 'time' => (int) $time, 'place' => $place, 'kind' => $kind, 'as' => $as, 'data' => $data );
	}

	/**
	 * The fixes. The log is the better list: it has Undo. An event is only a line when the log does not have it, such as a copy that
	 * was deleted after 30 days, or a fix that is out of the log by now.
	 *
	 * @param array $events Events about fixes, newest first.
	 * @param array $all    All events.
	 * @param array $log    Log of the fixes.
	 * @param int   $since  Only from this time on.
	 * @return array Lines.
	 */
	private static function fixes( $events, $all, $log, $since ) {
		$out = array();
		foreach ( array_reverse( $log ) as $l ) {
			if ( ! empty( $l['again'] ) || $l['time'] < $since ) {
				continue;
			}
			// Open: PHP was stopped in it, and its test comes. Nobody knows yet if it worked. Or a timer goes on with it.
			$l['more'] = GuardNgin_Fixes::unfinished( $l );
			$open      = isset( $l['open'] ) || $l['more'];
			$who       = '';
			foreach ( $l['undone'] ? $all : array() as $e ) {
				if ( $e['id'] === $l['fix'] && abs( $e['time'] - $l['undone'] ) < 5 && 0 === strpos( $e['title'], 'Taken back' ) ) {
					$who = isset( $e['data']['by'] ) ? (string) $e['data']['by'] : $e['user'];
				}
			}
			$out[] = self::line( $l['time'], 'fixes', $l['undone'] ? 'undone' : ( $open ? '' : ( $l['ok'] ? 'done' : 'failed' ) ), 'say_fix', array( 'line' => $l, 'who' => $who ) );
		}
		foreach ( $events as $e ) {
			if ( ! self::in_log( $e, $log, $since ) ) {
				$out[] = self::line( $e['time'], 'fixes', isset( $e['data']['ok'] ) && ! $e['data']['ok'] ? 'failed' : ( 0 === strpos( $e['title'], 'Taken back' ) ? 'undone' : 'done' ), 'say_fix_event', $e );
			}
		}
		return $out;
	}

	/**
	 * lane 161-clear: a fix that switches a plugin on or off has its own line, with Undo. So the same change is not a second line under
	 * "Website changes". Only when GuardNgin did it, and when that line names the plugin: what stands nowhere else stays.
	 *
	 * @param array $events Changes, newest first.
	 * @param array $fixes  Lines of the fixes.
	 * @return array Changes that no fix says.
	 */
	private static function others( $events, $fixes ) {
		$said = array();
		foreach ( $fixes as $f ) {
			$d    = $f['data'];
			$l    = isset( $d['line'] ) ? $d['line'] : array( 'fix' => $d['id'], 'message' => $d['title'] . ' ' . GuardNgin_Events::more( $d ), 'undone' => 0 );
			$all  = GuardNgin_Fixes::all();
			$text = $l['message'] . ' ' . ( isset( $all[ $l['fix'] ] ) ? $all[ $l['fix'] ]['title'] : '' );
			foreach ( array_filter( array( $f['time'], (int) $l['undone'] ) ) as $time ) {
				$said[] = array( $time, $text );
			}
		}
		return array_values( array_filter( $events, static function ( $e ) use ( $said ) {
			$names = isset( self::PLUGINS[ $e['id'] ] ) && ! empty( $e['data']['own'] ) && ! isset( $e['data']['found'] ) ? self::called( $e ) : array();
			foreach ( $names ? $said : array() as $x ) {
				// The line has the time of its start or of its end, and a long change takes hours.
				if ( abs( $e['time'] - $x[0] ) <= self::LONG && str_ireplace( $names, '', $x[1] ) !== $x[1] ) {
					return false;
				}
			}
			return true;
		} ) );
	}

	/**
	 * lane 161-clear: how a fix can call the plugin of an event. "Wordfence Security" is Wordfence there, and nobody writes the whole name of
	 * "All-In-One Security (AIOS) - Security and Firewall".
	 *
	 * @param array $e Event.
	 * @return string[] Names.
	 */
	private static function called( $e ) {
		list( $name, $folder ) = self::name( $e );
		$out = array( $name, trim( (string) preg_replace( '~\s*(?:\(|:| [-\x{2013}\x{2014}|] ).*$~su', '', $name ) ) );
		foreach ( array_merge( array_values( GuardNgin_Standard_Install::PLUGINS ), array_values( GuardNgin_Security_Swap::PLUGINS ) ) as $p ) {
			if ( dirname( $p['file'] ) === $folder ) {
				$out[] = $p['name'];
			}
		}
		return array_values( array_filter( $out, 'strlen' ) );
	}

	/**
	 * lane 161-clear: what does not work again and again for the same reason is one line, with the last time. Something else about the same
	 * fix in between, such as one that worked, begins a new one.
	 *
	 * @param array $lines Lines of the fixes.
	 * @return array
	 */
	private static function once( $lines ) {
		$out  = array();
		$last = array(); // Fix => place in $out, and what it said.
		$n    = array_keys( $lines );
		array_multisort( array_column( $lines, 'time' ), SORT_DESC, $n, $lines );
		foreach ( $lines as $line ) {
			$d   = $line['data'];
			$id  = isset( $d['line'] ) ? $d['line']['fix'] : $d['id'];
			$say = 'failed' === $line['kind'] ? ( isset( $d['line'] ) ? $d['line']['message'] : GuardNgin_Events::more( $d ) ) : '';
			if ( '' !== $say && isset( $last[ $id ] ) && $last[ $id ][1] === $say ) {
				$out[ $last[ $id ][0] ]['data']['tries'][] = $line['time'];
				continue;
			}
			$last[ $id ] = array( count( $out ), $say );
			'' === $say || $line['data']['tries'] = array( $line['time'] );
			$out[] = $line;
		}
		return $out;
	}

	/**
	 * Lane less-notices: small clean-ups that come again and again and have no Undo are one line a day, with the sum. The log keeps each of them, and
	 * the line opens to a list of them. What a person pressed, and what did not work, has its own line.
	 *
	 * @param array $lines Lines of the fixes.
	 * @return array
	 */
	private static function tidied( $lines ) {
		$days = array();
		foreach ( $lines as $k => $line ) {
			$d = $line['data'];
			// What is out of the log by now is an event, see fixes().
			$l = isset( $d['line'] ) ? $d['line'] : array( 'fix' => $d['id'], 'time' => $d['time'], 'by' => isset( $d['data']['by'] ) ? $d['data']['by'] : $d['user'], 'message' => isset( $d['data']['message'] ) ? $d['data']['message'] : $d['title'] );
			if ( 'done' === $line['kind'] && in_array( (string) $l['by'], array( '', 'automatic' ), true ) && isset( self::SMALL[ $l['fix'] ] ) && preg_match( '~^(?:Deleted \d+ |The cache is cleared\b)~', (string) $l['message'] ) ) {
				$days[ self::day( $line['time'] ) ][ $k ] = $l;
			}
		}
		foreach ( $days as $all ) {
			if ( count( $all ) < 2 ) {
				continue;
			}
			$lines = array_diff_key( $lines, $all );
			usort( $all, static function ( $a, $b ) {
				return $b['time'] - $a['time'];
			} );
			$lines[] = self::line( $all[0]['time'], 'fixes', 'done', 'say_small', $all );
		}
		return array_values( $lines );
	}

	/**
	 * Lane less-notices: the small clean-ups of one day, with the sum.
	 *
	 * @param array $all Lines of the log, newest first.
	 * @return array title, note, list.
	 */
	private static function say_small( $all ) {
		$sum  = array();
		$size = array();
		$list = array();
		foreach ( $all as $l ) {
			$fix          = $l['fix'];
			$n            = 'rocket-bloat' !== $fix && preg_match( '~^Deleted (\d+) ~', $l['message'], $m ) ? (int) $m[1] : 1;
			$sum[ $fix ]  = ( isset( $sum[ $fix ] ) ? $sum[ $fix ] : 0 ) + $n;
			$size[ $fix ] = ( isset( $size[ $fix ] ) ? $size[ $fix ] : 0 ) + ( preg_match( '~, (\d+(?:\.\d+)?) ([KMG])B\b~', $l['message'], $m ) ? $m[1] * array( 'K' => 1024, 'M' => 1048576, 'G' => 1073741824 )[ $m[2] ] : 0 );
			$list[]       = '<li>' . self::time( $l['time'] ) . '<span>' . esc_html( GuardNgin_Words::plain( $l['message'] ) ) . '</span></li>';
		}
		$say = array();
		foreach ( array_intersect_key( self::SMALL, $sum ) as $fix => $words ) {
			$say[] = sprintf( $words[ 1 === $sum[ $fix ] ? 0 : 1 ], $sum[ $fix ] ) . ( $size[ $fix ] >= 1024 ? ', ' . GuardNgin_Tools::mb( $size[ $fix ] ) : '' );
		}
		return array( 'title' => 'Cleaned up: ' . implode( ', ', $say ), 'note' => 'GuardNgin did this by itself, ' . count( $all ) . ' times' . ( self::day( $all[0]['time'] ) === self::day( time() ) ? ' today' : '' ) . '.', 'list' => $list, 'key' => 'small-' . self::day( $all[0]['time'] ) );
	}

	/**
	 * How often something was tried, for its line.
	 *
	 * @param array $d Data of a line.
	 * @return string With a space before it. Empty = once.
	 */
	private static function tries( $d ) {
		return isset( $d['tries'] ) && count( $d['tries'] ) > 1 ? ' Tried ' . count( $d['tries'] ) . ' times since ' . GuardNgin_UI::date( min( $d['tries'] ) ) . '.' : '';
	}

	/**
	 * Is this event in the log of the fixes already?
	 *
	 * @param array $e     Event.
	 * @param array $log   Log.
	 * @param int   $since The lines from this time on are shown.
	 * @return bool
	 */
	private static function in_log( $e, $log, $since ) {
		$all   = GuardNgin_Fixes::all();
		$title = isset( $all[ $e['id'] ] ) ? $all[ $e['id'] ]['title'] : '';
		$says  = isset( $e['data']['message'] ) ? $e['data']['message'] : $e['title'];
		foreach ( $log as $l ) {
			if ( $l['fix'] !== $e['id'] || $l['time'] > $e['time'] + 1 ) {
				continue;
			}
			if ( $l['undone'] && 0 === strpos( $e['title'], 'Taken back: ' ) && abs( $l['undone'] - $e['time'] ) < 5 ) {
				return $l['time'] >= $since; // An old fix that was taken back now: its own line is further back.
			}
			if ( ( 'known-admin' === $l['fix'] && abs( $l['time'] - $e['time'] ) < 5 ) || in_array( $e['title'], array( $title, $title . '. This did not work' ), true ) || ( '' !== $says && ( $says === $l['message'] || /* lane 156: a long one is cut in the title */ GuardNgin_Events::cut( wp_strip_all_tags( $l['message'] ) ) === $e['title'] ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Changes of the website.
	 *
	 * @param array $events Events, newest first.
	 * @return array Lines.
	 */
	private static function changes( $events ) {
		$out  = array();
		$last = array();
		foreach ( $events as $e ) {
			$d     = is_array( $e['data'] ) ? $e['data'] : array();
			$found = isset( $d['found'] );
			$group = '';
			if ( 'update' === $e['type'] && self::went_well( $d ) ) {
				$group = self::day( $e['time'] ) . ' ' . $e['id'];
			} elseif ( isset( self::PLUGINS[ $e['id'] ] ) && ! $found ) {
				$group = $e['id'] . ' ' . $e['user'];
				$old   = isset( $last[ $group ] ) ? end( $out[ $last[ $group ] ]['data'] )['time'] : 0;
				if ( $old - $e['time'] > self::NEAR || self::day( $old ) !== self::day( $e['time'] ) ) {
					unset( $last[ $group ] );
				}
			}
			if ( '' !== $group && isset( $last[ $group ] ) ) {
				$out[ $last[ $group ] ]['data'][] = $e;
				continue;
			}
			$last[ $group ] = count( $out );
			$out[]          = self::line( $e['time'], 'changes', isset( self::CHANGES[ $e['type'] ] ) ? self::CHANGES[ $e['type'] ] : '', 'update' === $e['type'] ? 'say_update' : ( isset( self::PLUGINS[ $e['id'] ] ) ? 'say_plugin' : 'say_change' ), array( $e ) );
		}
		return $out;
	}

	/**
	 * Is this an update that did what it should, with all its versions?
	 *
	 * @param array $d Data of the event.
	 * @return bool
	 */
	private static function went_well( $d ) {
		return ! empty( $d['ok'] ) && ! empty( $d['from'] ) && ! empty( $d['now'] ) && ! empty( $d['name'] ) && version_compare( $d['now'], $d['from'], '>' );
	}

	/**
	 * The checks: each round with what was new and what was solved, and the points that were found between two rounds. The events say
	 * each of them once. The list of a round has also what was said before it, so from there comes only what no event says.
	 *
	 * @param array $events Events about points, newest first.
	 * @param int   $since  Only from this time on.
	 * @return array Lines.
	 */
	private static function checks( $events, $since ) {
		$rounds = GuardNgin_Runner::history();
		$first  = count( $rounds ) < GuardNgin_Runner::ROUNDS;
		$out    = array();
		$quiet  = array();
		$used   = array();
		$before = 0;
		// Two checks can be minutes apart, such as after two updates. Each event belongs to the one that is nearest in time.
		$near = array();
		foreach ( $events as $n => $e ) {
			foreach ( $rounds as $k => $r ) {
				$far = abs( $e['time'] - $r['time'] );
				if ( $far <= self::NEAR && ( ! isset( $near[ $n ] ) || $far < $near[ $n ][1] ) ) {
					$near[ $n ] = array( $k, $far );
				}
			}
		}
		// Lane less-notices: what only our team can solve is in the log and not on the screen.
		$ours   = static function ( $e ) {
			return in_array( $e['id'], GuardNgin_Tools::OURS, true );
		};
		$titles = array_column( array_filter( $events, $ours ), 'title' );
		foreach ( $rounds as $k => $r ) {
			$news = array();
			$told = array_fill_keys( preg_replace( '~^~', 'solved ', $titles ), true );
			foreach ( $r['time'] >= $since ? $events : array() as $n => $e ) {
				if ( $e['time'] <= $before - self::NEAR || $e['time'] > $r['time'] + self::NEAR || ( isset( $near[ $n ] ) && $near[ $n ][0] > $k ) ) {
					continue;
				}
				$told[ $e['type'] . ' ' . ( 'solved' === $e['type'] ? $e['title'] : $e['id'] ) ] = true;
				if ( isset( $near[ $n ] ) && $near[ $n ][0] === $k ) {
					$used[ $n ] = true;
					if ( $ours( $e ) ) {
						continue;
					}
					$news[] = array( $e['type'], $e['id'], $e['title'], 'urgent' === $e['status'], self::solver( $e ) ); // lane solved
				}
			}
			$before = $r['time'];
			if ( $r['time'] < $since ) {
				continue;
			}
			foreach ( array_diff( $r['new'], GuardNgin_Tools::OURS ) as $id ) {
				isset( $told[ 'problem ' . $id ] ) || ! isset( $r['problems'][ $id ] ) || ( $news[] = array( 'problem', $id, $r['problems'][ $id ], false ) );
			}
			foreach ( array_values( $r['solved'] ) as $n => $title ) {
				isset( $told[ 'solved ' . $title ] ) || ( $news[] = array( 'solved', '', $title, false, isset( $r['by'][ $n ] ) ? $r['by'][ $n ] : '' ) );
			}
			$data = array( 'news' => $news, 'first' => $first && 0 === $k, 'open' => count( $r['problems'] ), 'times' => array( $r['time'] ), 'left' => empty( $r['kind'] ) && ! empty( $r['left'] ) ? $r['left'] : array() );
			$day  = self::day( $r['time'] );
			if ( ! $news && ! $data['left'] && isset( $quiet[ $day ] ) ) {
				// Nothing new, once more on this day.
				$out[ $quiet[ $day ] ]['time']            = $r['time'];
				$out[ $quiet[ $day ] ]['data']['open']    = $data['open'];
				$out[ $quiet[ $day ] ]['data']['times'][] = $r['time'];
				continue;
			}
			if ( ! $news && ! $data['left'] ) {
				$quiet[ $day ] = count( $out );
			}
			$out[] = self::check( $r['time'], $data );
		}
		$between = array();
		foreach ( array_diff_key( $events, $used, array_filter( $events, $ours ) ) as $e ) {
			$at = count( $between ) - 1;
			if ( $at < 0 || $between[ $at ]['last'] - $e['time'] > self::NEAR || self::day( $between[ $at ]['time'] ) !== self::day( $e['time'] ) ) {
				$between[ ++$at ] = array( 'time' => $e['time'], 'news' => array() );
			}
			$between[ $at ]['last']   = $e['time'];
			$between[ $at ]['news'][] = array( $e['type'], $e['id'], $e['title'], 'urgent' === $e['status'], self::solver( $e ) );
		}
		foreach ( $between as $x ) {
			$out[] = self::check( $x['time'], array( 'news' => $x['news'], 'first' => false, 'open' => 1, 'times' => array( $x['time'] ), 'left' => array() ) );
		}
		return $out;
	}

	/**
	 * lane solved: who solved the point of this event?
	 *
	 * @param array $e Event.
	 * @return string Id of GuardNgin_Solved. Empty = not known, or it is not about that.
	 */
	private static function solver( $e ) {
		return 'solved' === $e['type'] && isset( $e['data']['by'] ) && is_string( $e['data']['by'] ) ? $e['data']['by'] : '';
	}

	/**
	 * The line of a check.
	 *
	 * @param int   $time Unix time.
	 * @param array $data news, first, open, times, left.
	 * @return array
	 */
	private static function check( $time, $data ) {
		$kinds = array_column( $data['news'], 0 );
		return self::line( $time, 'checks', in_array( 'problem', $kinds, true ) ? 'found' : ( $kinds ? 'solved' : '' ), 'say_check', $data );
	}

	/**
	 * Emails.
	 *
	 * @param int $since Only from this time on.
	 * @return array Lines.
	 */
	private static function emails( $since ) {
		$out = array();
		foreach ( array_reverse( GuardNgin_Maillog::all() ) as $l ) {
			if ( $l['time'] >= $since ) {
				$out[] = self::line( $l['time'], 'emails', 'sent' === $l['result'] ? 'sent' : 'bad', 'say_email', $l );
			}
		}
		return $out;
	}

	/**
	 * lane activity: who logged in, and who changed what.
	 *
	 * @param int    $since  Only from this time on.
	 * @param string $kind   Filter, may be empty.
	 * @param string $who    Whose work, may be empty.
	 * @param int    $before Only until this time, 0 = now.
	 * @return array Lines.
	 */
	private static function activity( $since, $kind = '', $who = '', $before = 0 ) {
		$out = array();
		foreach ( GuardNgin_Activity_Page::lines( $since, $kind, $who, $before, self::MOST, self::NEAR ) as $l ) {
			$out[] = self::line( $l['time'], 'activity', $l['kind'], 'say_activity', $l['data'] );
		}
		return $out;
	}

	/**
	 * lane activity: the words of such a line.
	 *
	 * @param array $rows Lines of the table.
	 * @return array title, note, flag, list, key.
	 */
	private static function say_activity( $rows ) {
		$say = GuardNgin_Activity_Page::say( $rows );
		foreach ( $say['rows'] as $one ) {
			$say['list'][] = '<li>' . self::time( $one['time'] ) . '<span>' . esc_html( $one['text'] ) . '</span></li>';
		}
		return $say + array( 'key' => $rows[0]['id'] );
	}

	/**
	 * One line of the page.
	 *
	 * @param array $line Line.
	 * @param array $at   See asked().
	 * @param bool  $here Is this the first one after "Show older"?
	 * @return string HTML, escaped.
	 */
	private static function row( $line, $at, $here ) {
		$say  = call_user_func( array( __CLASS__, $line['as'] ), $line['data'], $line );
		$say += array( 'note' => '', 'flag' => '', 'list' => array(), 'end' => '' );
		if ( isset( $say['works'] ) ) {
			// lane clean-progress: no tick before the end.
			$x = $say['works'];
			return '<div class="gn-row"' . GuardNgin_Works::data( $x['key'], $x ) . '>' . self::time( $line['time'], $here ? ' id="gn-older"' : '' ) . GuardNgin_UI::ic( 'checks' ) . '<span class="gn-who"><b>' . ( 'all' === $at['place'] ? '<span class="screen-reader-text">' . esc_html( self::PLACES[ $line['place'] ] ) . ': </span>' : '' ) . esc_html( $say['title'] ) . GuardNgin_Works::flag( $x ) . '</b> ' . GuardNgin_Works::say( $x, $say['note'] ) . '</span>' . $say['end'] . '</div>';
		}
		$head = self::time( $line['time'], $here ? ' id="gn-older"' : '' ) . self::drawing( $line, $say['flag'] ) . '<span class="gn-who"><b>' . ( 'all' === $at['place'] ? '<span class="screen-reader-text">' . esc_html( self::PLACES[ $line['place'] ] ) . ': </span>' : '' ) . esc_html( $say['title'] ) . self::flag( $say['flag'] ) . '</b>' . ( '' === $say['note'] ? '' : ' <span>' . esc_html( $say['note'] ) . '</span>' ) . '</span>';
		return $say['list'] ? GuardNgin_UI::fold( $line['place'] . '-' . ( isset( $say['key'] ) ? $say['key'] : $line['time'] ), $head, '<ul class="gn-lines">' . implode( '', $say['list'] ) . '</ul>' ) : '<div class="gn-row">' . $head . $say['end'] . '</div>';
	}

	/**
	 * lane clean-progress: one line of the log as it is now, for a page that is open.
	 *
	 * @param array $l Line of the log.
	 * @return string HTML, escaped.
	 */
	public static function one( $l ) {
		$all  = GuardNgin_Events::all();
		$line = self::fixes( array(), $all, array( $l ), 0 );
		return $line ? self::row( $line[0], array( 'place' => 'all' ), false ) : '';
	}

	/**
	 * A fix from the log, with its Undo.
	 *
	 * @param array $x line, who.
	 * @return array title, note, flag, end.
	 */
	private static function say_fix( $x ) {
		$l    = $x['line'];
		$all  = GuardNgin_Fixes::all();
		$own  = isset( $all[ $l['fix'] ] ) ? GuardNgin_Words::plain( $all[ $l['fix'] ]['title'] ) : $l['fix'];
		$by   = 'automatic' === $l['by'] || '' === $l['by'] ? '' : ' By ' . $l['by'] . '.';
		$text = GuardNgin_Words::plain( $l['message'] );
		if ( $l['undone'] ) {
			// lane clean-progress: it was stopped before its end, so its text still says that it is at work.
			return array( 'title' => 0 === strpos( $text, 'GuardNgin is ' ) ? $own : self::sentence( $own, $text )[0], 'flag' => 'Taken back', 'note' => 'Taken back ' . ( self::day( $l['undone'] ) === self::day( $l['time'] ) ? 'at ' . wp_date( 'H:i', $l['undone'] ) : 'on ' . GuardNgin_UI::date( $l['undone'] ) ) . ( '' === $x['who'] ? '' : ' by ' . $x['who'] ) . '.' );
		}
		// lane clean-progress: a deletion or its Undo is at work. Undo only when it can stop it at this moment.
		$now = '' !== GuardNgin_Clean_List::slug( $l['fix'] ) ? GuardNgin_Clean_Now::of( $l ) : null;
		if ( $now ) {
			return array( 'title' => $own, 'works' => $now, 'note' => $by, 'end' => $l['ok'] && $now['undo'] ? self::undo( $l, $own ) : '' );
		}
		if ( $l['more'] || isset( $l['open'] ) ) {
			return array( 'title' => $own, 'flag' => 'Not finished', 'note' => ( $l['more'] ? GuardNgin_Words::plain( $l['more'] ) : $text ) . $by, 'end' => $l['ok'] ? self::undo( $l, $own ) : '' );
		}
		if ( ! $l['ok'] ) {
			return array( 'title' => $own, 'flag' => 'Did not work', 'note' => $text . self::tries( $x ) . $by );
		}
		list( $title, $note ) = self::sentence( $own, $text );
		return array( 'title' => $title, 'note' => trim( $note . $by ), 'end' => self::undo( $l, $own ) );
	}

	/**
	 * The button that takes a fix back.
	 *
	 * @param array  $l     Line of the log.
	 * @param string $title Title of the fix.
	 * @return string HTML, escaped. Empty when there is no way back.
	 */
	private static function undo( $l, $title ) {
		$all = GuardNgin_Fixes::all();
		// join 160: a deletion can be stopped in the middle, and say_fix() has asked whether now. The other long ones only when they are over.
		// The same question as GuardNgin_Fixes::put_back(): without the state from before there is nothing to go back to.
		if ( empty( $all[ $l['fix'] ]['undo'] ) || ( ! is_array( $l['old'] ) && 'known-admin' !== $l['fix'] ) || ( '' === GuardNgin_Clean_List::slug( $l['fix'] ) && GuardNgin_Fixes::unfinished( $l ) ) || GuardNgin_Fixes::is_over( $l ) ) {
			return '';
		}
		return '<button type="button" class="gn-btn gn-small" data-do="undo"' . GuardNgin_UI::data( array( 'key' => $l['key'] ) + GuardNgin_Words::back( $l['fix'] ) ) . '>Undo<span class="screen-reader-text">: ' . esc_html( $title . ', ' . GuardNgin_UI::date( $l['time'] ) ) . '</span></button>';
	}

	/**
	 * What a fix said at its end starts with what is different now: "Registration is off." That is the title, and the rest is under it.
	 * When the first sentence is too long, or says nothing without another one, the title of the fix stays.
	 *
	 * @param string $own  Title of the fix.
	 * @param string $text What it said.
	 * @return array Title, note.
	 */
	private static function sentence( $own, $text ) {
		if ( preg_match( '~^(.{8,110}?)\.(?:\s+(.*))?$~s', $text, $m ) && ! preg_match( '~^(?:It|They|These|This|That|Nothing|The rule|The point|The setting)\b~', $m[1] ) ) {
			return array( $m[1], isset( $m[2] ) ? $m[2] : '' );
		}
		return array( $own, $text );
	}

	/**
	 * Something about a fix that is not in its log.
	 *
	 * @param array $e Event.
	 * @return array title, note, flag.
	 */
	private static function say_fix_event( $e ) {
		$bad = isset( $e['data']['ok'] ) && ! $e['data']['ok'];
		$who = isset( $e['data']['by'] ) && 'automatic' !== $e['data']['by'] ? (string) $e['data']['by'] : $e['user'];
		return array( 'title' => GuardNgin_Words::plain( preg_replace( '~\. This did not work$~', '', $e['title'] ) ), 'flag' => $bad ? 'Did not work' : '', 'note' => trim( GuardNgin_Words::plain( GuardNgin_Events::more( $e ) ) . self::tries( $e ) . ( '' === $who ? '' : ' By ' . $who . '.' ) ) );
	}

	/**
	 * One or several updates of the same thing on one day.
	 *
	 * @param array $events Events, newest first.
	 * @return array title, note, flag, list.
	 */
	private static function say_update( $events ) {
		$e = $events[0];
		$d = is_array( $e['data'] ) ? $e['data'] : array();
		if ( empty( $d['name'] ) || empty( $d['now'] ) ) {
			return array( 'title' => GuardNgin_Words::plain( $e['title'] ), 'flag' => 'todo' === $e['status'] ? 'Did not work' : '', 'note' => trim( GuardNgin_Words::plain( GuardNgin_Events::more( $e ) ) ) );
		}
		$from = isset( $d['from'] ) ? (string) $d['from'] : '';
		if ( empty( $d['ok'] ) && isset( $d['how'] ) && 'guardngin' === $d['how'] && $from === $d['now'] && ! empty( $d['to'] ) ) {
			// join 1.7.0: the reason is the end of a sentence there.
			$why = empty( $d['why'] ) ? '' : ' ' . ucfirst( rtrim( $d['why'], '.' ) ) . '.';
			return array( 'title' => $d['name'] . ' was not updated', 'flag' => 'Did not work', 'note' => 'GuardNgin tried ' . $d['to'] . ' and kept ' . $from . '.' . $why );
		}
		if ( empty( $d['ok'] ) ) {
			return array( 'title' => $d['name'] . ' was not updated', 'flag' => 'Did not work', 'note' => trim( ( $from === $d['now'] ? 'It stays at ' . $from : 'It has version ' . $d['now'] . ' now' ) . ( empty( $d['to'] ) || $d['to'] === $d['now'] ? '' : ', not ' . $d['to'] ) . self::by( $e ) . '. ' . ( isset( $d['why'] ) ? $d['why'] : '' ) ) );
		}
		if ( $from === $d['now'] ) {
			return array( 'title' => $d['name'] . ' was installed again', 'note' => 'Version ' . $from . self::by( $e ) );
		}
		$old = end( $events );
		if ( 1 === count( $events ) ) {
			return array( 'title' => $d['name'] . ( self::went_well( $d ) || '' === $from ? ' updated' : ' went back to an older version' ), 'note' => ( '' === $from ? 'Version ' : $from . ' to ' ) . $d['now'] . self::by( $e ) );
		}
		$list = array();
		foreach ( $events as $x ) {
			$list[] = '<li>' . self::time( $x['time'] ) . '<span>' . esc_html( $x['data']['from'] . ' to ' . $x['data']['now'] . self::by( $x ) ) . '</span></li>';
		}
		return array( 'title' => $d['name'] . ' updated, ' . count( $events ) . ' times' . ( self::day( $e['time'] ) === self::day( time() ) ? ' today' : '' ), 'note' => $old['data']['from'] . ' to ' . $d['now'], 'list' => $list );
	}

	/**
	 * Who did it, at the end of a note.
	 *
	 * @param array $e Event.
	 * @return string Empty when nobody knows.
	 */
	private static function by( $e ) {
		$how = isset( $e['data']['how'] ) ? $e['data']['how'] : '';
		$by  = array( 'guardngin' => ', by GuardNgin', 'auto' => ', by WordPress itself', 'outside' => ', from outside WordPress' );
		return isset( $by[ $how ] ) ? $by[ $how ] : ( '' === (string) $e['user'] ? '' : ', by ' . $e['user'] );
	}

	/**
	 * One or several plugins that were installed, switched on or off, or deleted. It always says which.
	 *
	 * @param array $events Events, newest first.
	 * @return array title, note, flag, list.
	 */
	private static function say_plugin( $events ) {
		$e    = $events[0];
		$did  = self::PLUGINS[ $e['id'] ];
		$data = is_array( $e['data'] ) ? $e['data'] : array();
		$end  = empty( $data['own'] ) ? ( $e['user'] ? 'By ' . $e['user'] . '.' : '' ) : 'By GuardNgin.';
		$list = array();
		if ( isset( $data['found'] ) ) {
			// Found by the comparison, in one event for all of them. It has up to 8 folders.
			$what  = isset( $data['what'] ) && is_array( $data['what'] ) ? array_filter( $data['what'], 'is_scalar' ) : array();
			$names = array_map( array( __CLASS__, 'name' ), $what );
			$n     = max( count( $names ), isset( $data['count'] ) ? (int) $data['count'] : 0 );
			$end   = 'Not through WordPress.';
		} else {
			$names = array_map( array( __CLASS__, 'name' ), $events );
			$n     = count( $names );
			foreach ( $n > 1 ? $events : array() as $k => $x ) {
				$list[] = '<li>' . self::time( $x['time'] ) . '<span>' . esc_html( self::text( $names[ $k ] ) ) . '</span></li>';
			}
		}
		$say = array_map( array( __CLASS__, 'text' ), $names );
		if ( $n > 1 || ! $names ) {
			return array( 'title' => $n > 1 ? $n . ' plugins ' . $did : 'A plugin was ' . $did, 'note' => trim( ( $say ? GuardNgin_Tools::join( $say, 8 ) . '. ' : 'Which one is not known. ' ) . $end ), 'list' => $list );
		}
		$known = '' !== $names[0][0];
		return array( 'title' => $known || '' !== $names[0][1] ? 'Plugin ' . $did . ': ' . $say[0] : 'A plugin was ' . $did, 'note' => trim( ( $known ? '' : ( '' === $names[0][1] ? 'Which one is not known. ' : 'Only the name of its folder is known. ' ) ) . $end ) );
	}

	/**
	 * Everything else: people, files, settings.
	 *
	 * @param array $events One event.
	 * @return array title, note, flag.
	 */
	private static function say_change( $events ) {
		$e    = $events[0];
		$say  = GuardNgin_Words::look( $e['id'], $e['title'] );
		$note = str_replace( ' > ', ' to ', GuardNgin_Words::plain( GuardNgin_Events::more( $e ) ) );
		if ( strpos( $e['title'], ', not through WordPress' ) ) {
			$note .= ( '' === $note ? '' : '. ' ) . 'Not through WordPress.';
		}
		$by = $e['user'] ? ( '' === $note ? 'By ' : ( '.' === substr( $note, -1 ) ? ' By ' : ', by ' ) ) . $e['user'] : '';
		return array( 'title' => $say['known'] ? $say['text'] : GuardNgin_Words::plain( $e['title'] ), 'flag' => 'urgent' === $e['status'] ? 'Urgent' : '', 'note' => $note . $by );
	}

	/**
	 * A check.
	 *
	 * @param array $d See checks().
	 * @return array title, note, list.
	 */
	private static function say_check( $d ) {
		$own  = GuardNgin_Solved::OWN; // lane solved
		$else = GuardNgin_Solved::OTHER;
		$rows = array( 'now' => array(), 'problem' => array(), 'solved' => array(), $own => array(), $else => array() ); // In this order.
		$n    = array( 'problem' => 0, 'solved' => 0 );
		foreach ( $d['news'] as $x ) {
			++$n[ $x[0] ];
			$who = 'solved' === $x[0] && isset( $x[4] ) && in_array( $x[4], array( $own, $else ), true ) ? $x[4] : ''; // lane solved: an older version did not write down who.
			$rows[ $who ? $who : ( $x[3] ? 'now' : $x[0] ) ][] = '<li><span>' . ( $who ? '' : ( 'solved' === $x[0] ? 'Solved: ' : 'New: ' ) ) . esc_html( GuardNgin_Words::look( $x[1], $x[2] )['text'] ) . self::flag( $x[3] ? 'Urgent' : '' ) . '</span></li>';
		}
		foreach ( array( $own => 'Fixed by GuardNgin', $else => 'Solved without GuardNgin' ) as $who => $name ) {
			$rows[ $who ] && array_unshift( $rows[ $who ], '<li class="gn-by"><b>' . $name . ': ' . count( $rows[ $who ] ) . '</b></li>' );
		}
		$list  = array_merge( ...array_values( $rows ) );
		$say   = ( $n['problem'] ? $n['problem'] . ' new' : '' ) . ( $n['problem'] && $n['solved'] ? ', ' : '' ) . ( $n['solved'] ? $n['solved'] . ' solved' : '' );
		$many  = count( $d['times'] );
		$left  = array_map( array( 'GuardNgin_Words', 'area' ), $d['left'] );
		foreach ( $many > 1 ? array_reverse( $d['times'] ) : array() as $time ) {
			$list[] = '<li>' . self::time( $time ) . '<span>Nothing new</span></li>';
		}
		return array(
			'title' => ( $many > 1 ? $many . ' checks: ' : ( $d['first'] ? 'First check: ' : 'Check: ' ) ) . ( $say ? $say : ( $d['open'] ? 'nothing new' : 'nothing found' ) ),
			'note'  => $left ? 'Did not finish: ' . GuardNgin_Tools::join( $left, 17 ) . '.' : '',
			'list'  => $list,
		);
	}

	/**
	 * An email. The subject is there only for the tests of GuardNgin.
	 *
	 * @param array $l Line of the list.
	 * @return array title, note, flag.
	 */
	private static function say_email( $l ) {
		$why = preg_match( '~\((.+)\)$~', $l['result'], $m ) ? ucfirst( $m[1] ) . '.' : '';
		return array( 'title' => '' === $l['subject'] ? 'An email of this website' : $l['subject'], 'flag' => 'sent' === $l['result'] ? '' : ( 'held' === $l['result'] ? 'Held back for a test' : 'Not sent' ), 'note' => trim( $l['to'] . ( '' === $why ? '' : '. ' . $why ) ) );
	}

	/**
	 * Names of plugins out of all events: folder => name.
	 *
	 * @param array $events Events.
	 * @return array
	 */
	private static function names( $events ) {
		$out = array();
		foreach ( $events as $e ) {
			$d    = is_array( $e['data'] ) ? $e['data'] : array();
			$file = 0 === strpos( $e['id'], 'plugin:' ) ? substr( $e['id'], 7 ) : ( isset( $d['plugin'] ) && is_string( $d['plugin'] ) ? $d['plugin'] : '' );
			if ( '' !== $file && ! empty( $d['name'] ) && is_string( $d['name'] ) ) {
				$out += array( self::folder( $file ) => $d['name'] );
			}
		}
		return $out;
	}

	/**
	 * Name of the plugin of an event, or what is known instead.
	 *
	 * @param array|string $e Event, or the file of the plugin.
	 * @return array Name, folder. Both can be empty.
	 */
	private static function name( $e ) {
		$d      = is_array( $e ) ? ( is_array( $e['data'] ) ? $e['data'] : array() ) : array( 'plugin' => $e );
		$folder = isset( $d['plugin'] ) && is_scalar( $d['plugin'] ) ? self::folder( (string) $d['plugin'] ) : '';
		$name   = ! empty( $d['name'] ) && is_string( $d['name'] ) ? $d['name'] : ( isset( self::$names[ $folder ] ) ? self::$names[ $folder ] : '' );
		return array( $name, $folder );
	}

	/**
	 * What a person reads for it.
	 *
	 * @param array $name See name().
	 * @return string
	 */
	private static function text( $name ) {
		return '' !== $name[0] ? $name[0] : ( '' !== $name[1] ? $name[1] : 'one without a name' );
	}

	/**
	 * Folder of a plugin.
	 *
	 * @param string $file Folder/file.php, or only the folder.
	 * @return string
	 */
	private static function folder( $file ) {
		return (string) strtok( $file, '/' );
	}

	/**
	 * A word beside the title.
	 *
	 * @param string $word Word, may be empty.
	 * @return string HTML, escaped.
	 */
	private static function flag( $word ) {
		return '' === $word ? '' : '&ensp;<span class="gn-new' . ( 'Urgent' === $word ? ' gn-new-now' : '' ) . '">' . esc_html( $word ) . '</span>';
	}

	/**
	 * The drawing of a place.
	 *
	 * @param string $place Place.
	 * @return string SVG.
	 */
	private static function icon( $place ) {
		$all = array( 'emails' => 'maillog', 'changes' => 'email', /* lane activity */ 'activity' => 'person' ); // An envelope, and a globe for the website.
		return GuardNgin_UI::ic( isset( $all[ $place ] ) ? $all[ $place ] : $place );
	}

	/**
	 * The drawing of a line. A change of the website shows what it is about: a person, a file, an address, a plugin.
	 *
	 * @param array  $line Line.
	 * @param string $flag The word beside its title.
	 * @return string SVG.
	 */
	private static function drawing( $line, $flag = '' ) {
		// join 1517: a repair has the tick only when it worked. A clock while its test still comes.
		$not = array( 'Did not work' => 'close', 'Not finished' => 'checks' );
		if ( 'fixes' === $line['place'] && isset( $not[ $flag ] ) ) {
			return GuardNgin_UI::ic( $not[ $flag ] );
		}
		if ( 'activity' === $line['place'] ) { // lane activity
			return GuardNgin_Activity_Page::icon( $line['data'][0] );
		}
		if ( 'changes' !== $line['place'] ) {
			return self::icon( $line['place'] );
		}
		$e = $line['data'][0];
		foreach ( array( explode( ':', $e['id'] )[0], $e['type'] ) as $is ) {
			if ( isset( self::DRAWINGS[ $is ] ) ) {
				return GuardNgin_UI::ic( self::DRAWINGS[ $is ] );
			}
		}
		return GuardNgin_UI::ic( 'settings' );
	}

	/**
	 * A time of the day.
	 *
	 * @param int    $time Unix time.
	 * @param string $more More for the element.
	 * @return string HTML, escaped.
	 */
	private static function time( $time, $more = '' ) {
		return '<time' . $more . ' datetime="' . esc_attr( gmdate( 'c', $time ) ) . '">' . esc_html( wp_date( 'H:i', $time ) ) . '</time>';
	}

	/**
	 * The day, for comparing.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	private static function day( $time ) {
		return wp_date( 'Y-m-d', $time );
	}

	/**
	 * The day, for a person.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	private static function day_name( $time ) {
		$day = self::day( $time );
		if ( self::day( time() ) === $day ) {
			return 'Today';
		}
		// Only with the date: a day can have 23 hours.
		if ( gmdate( 'Y-m-d', (int) strtotime( self::day( time() ) . ' 12:00 UTC' ) - DAY_IN_SECONDS ) === $day ) {
			return 'Yesterday, ' . wp_date( 'j M', $time );
		}
		return wp_date( time() - $time < 300 * DAY_IN_SECONDS ? 'l, j M' : 'l, j M Y', $time );
	}
}
