<?php
/**
 * On which page can a visitor see a part of a page builder?
 *
 * A footer, a header or a template is shown by conditions: everywhere, or only on one kind of page. No text in the database says
 * where, and each builder keeps its conditions in its own way. So pages are opened as a visitor, the home page first, then one of
 * each kind and some more, until the part is seen. A search can go on in the next request, and its answer is kept.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Places
 */
class GuardNgin_Places {

	/** Option: what was looked for => page (0 = the home page, null = not seen), looked (pages so far), time, end (is the search over?), dark (a page did not answer). */
	const OPTION = 'guardngin_places';

	/** So many pages are opened for one part, and so many answers are kept. */
	const MAX  = 10;
	const KEEP = 60;

	/** Option: which parts are named by other posts. last, to (place), by, in (see note()), time, seconds, end, full (everything was read), odd (a text could not be searched). */
	const PARTS = 'guardngin_parts';
	const NONE  = array( 'last' => 0, 'to' => null, 'by' => array(), 'in' => array(), 'time' => 0, 'seconds' => 0, 'end' => false, 'full' => false, 'odd' => false );

	/**
	 * Seconds of work in one round, for the pages and for the database.
	 *
	 * @var float
	 */
	public static $work = 60;

	/**
	 * Pages that this request has opened: number => text, null = no answer.
	 *
	 * @var array
	 */
	public static $html = array();

	/**
	 * Answers of a read-only run, which may not save anything.
	 *
	 * @var array
	 */
	private static $memory = array();
	private static $parts  = array();

	/**
	 * Look for a page that shows something.
	 *
	 * @param string   $key   Its name here.
	 * @param callable $has   Gets the text of a page. Is it there?
	 * @param int      $first A page to begin with, 0 = none.
	 * @return int|null|false Page, 0 = the home page. Null = on none of them. False = the time is up, ask again.
	 */
	public static function find( $key, $has, $first = 0 ) {
		$all  = self::all();
		$row  = ( isset( $all[ $key ] ) ? $all[ $key ] : array() ) + array( 'page' => null, 'looked' => array(), 'time' => 0, 'end' => true, 'dark' => false );
		$age  = time() - $row['time'];
		$keep = wp_doing_cron() ? 20 * HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS;
		if ( $row['end'] && null === $row['page'] && ! $row['dark'] && $age < $keep ) {
			return null;
		}
		if ( $row['end'] || $age > HOUR_IN_SECONDS ) {
			$row = array( 'looked' => array(), 'end' => false, 'dark' => false ) + $row;
		}
		$todo = array_values( array_diff( self::pages( array( (int) $row['page'], $first ) ), $row['looked'] ) );
		foreach ( $todo as $n => $page ) {
			$html = self::open( $page );
			if ( null !== $html && call_user_func( $has, $html ) ) {
				self::keep( array( $key => array( 'page' => $page, 'looked' => array(), 'end' => true ) + $row ) );
				return $page;
			}
			$row['dark']     = $row['dark'] || null === $html;
			$row['looked'][] = $page;
			if ( isset( $todo[ $n + 1 ] ) && ( ! GuardNgin_Job::more() || GuardNgin_Job::left() < 10 ) ) {
				self::keep( array( $key => $row ) );
				return false;
			}
		}
		self::keep( array( $key => array( 'page' => null, 'looked' => array(), 'end' => true ) + $row ) );
		return null;
	}

	/**
	 * The page of the last search.
	 *
	 * @param string $key Name.
	 * @return int 0 = the home page, or not known.
	 */
	public static function known( $key ) {
		$all = self::all();
		return isset( $all[ $key ]['page'] ) ? (int) $all[ $key ]['page'] : 0;
	}

	/**
	 * lane 155. Did the last search not see it, while a page did not open? Then it can be on that page, and the next round looks again.
	 *
	 * @param string $key Name.
	 * @return bool
	 */
	public static function is_dark( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) && ! isset( $all[ $key ]['page'] ) && ! empty( $all[ $key ]['dark'] );
	}

	/**
	 * Address of a page.
	 *
	 * @param int|null $page Page, 0 = the home page.
	 * @return string
	 */
	public static function url( $page ) {
		return $page ? (string) get_permalink( $page ) : home_url( '/' );
	}

	/**
	 * A part, and where it is seen, for a detail line.
	 *
	 * @param string   $title Title of the part.
	 * @param int|null $page  What find() gave.
	 * @return string
	 */
	public static function words( $title, $page ) {
		if ( null === $page ) {
			return $title . ', its page is not known';
		}
		return $title . ', seen on ' . ( $page ? '"' . ( '' === (string) get_the_title( $page ) ? 'page ' . $page : get_the_title( $page ) ) . '"' : 'the home page' );
	}

	/**
	 * Look for many things at once. Every page is opened only once, and everything is looked for in it. So a slow website pays for 10
	 * pages and not for 10 pages for each thing. What is found is kept after every page. A search that reaches its limit goes on in
	 * the next round with the pages that are left.
	 *
	 * @param array $things Name as in find() => array( callable as in find(), page to begin with or 0 ).
	 * @param array $look   Its place, empty to begin with. At the end seen has name => page. What is not in it was not seen.
	 *                      limit = did the search end before all pages were opened?
	 * @param bool  $tired  The last request was stopped here: no page is opened any more in this round.
	 * @return bool False = the time of this request is up, ask again.
	 */
	public static function search( $things, &$look, $tired = false ) {
		if ( ! $look ) {
			$look = self::begin( $things );
		}
		$left = array_diff_key( $things, $look['seen'], $look['not'] );
		if ( $tired ) {
			$look['limit'] = $look['limit'] || $left;
			$look['pages'] = array();
		}
		while ( $left && $look['pages'] ) {
			$page  = array_shift( $look['pages'] );
			$start = GuardNgin_Pace::clock();
			$html  = self::open( $page );
			$rows  = array();
			foreach ( $left as $key => $thing ) {
				if ( null !== $html && call_user_func( $thing[0], $html ) ) {
					$look['seen'][ $key ] = $page;
					$rows[ $key ]         = array( 'page' => $page, 'looked' => array(), 'end' => true, 'dark' => false );
					unset( $left[ $key ] );
				}
			}
			$look['opened'][] = $page;
			$look['dark']     = $look['dark'] || null === $html;
			$look['seconds'] += GuardNgin_Pace::clock() - $start;
			self::keep( $rows );
			if ( $look['pages'] && $look['seconds'] >= self::$work ) {
				$look['limit'] = (bool) $left;
				$look['pages'] = array();
			}
			if ( $left && $look['pages'] && ( ! GuardNgin_Job::more() || GuardNgin_Job::left() < 10 ) ) {
				return false;
			}
		}
		$all  = self::all();
		$rows = array();
		foreach ( array_keys( $left ) as $key ) {
			$row = ( isset( $all[ $key ] ) ? $all[ $key ] : array() ) + array( 'page' => null, 'looked' => array(), 'end' => true );
			if ( null !== $row['page'] && ! in_array( $row['page'], $look['opened'], true ) ) {
				$look['seen'][ $key ] = $row['page']; // Nobody opened that page in this round. It is the first one in the next round.
				continue;
			}
			$rows[ $key ] = array( 'page' => null, 'looked' => $look['limit'] ? array_values( array_unique( array_merge( $row['end'] ? array() : $row['looked'], $look['opened'] ) ) ) : array(), 'end' => ! $look['limit'], 'dark' => $look['dark'] );
		}
		$rows && self::keep( $rows );
		return true;
	}

	/**
	 * The start of a search for many things.
	 *
	 * @param array $things See search().
	 * @return array Place.
	 */
	private static function begin( $things ) {
		$all    = self::all();
		$look   = array( 'seen' => array(), 'not' => array(), 'pages' => array(), 'opened' => array(), 'seconds' => 0, 'dark' => false, 'limit' => false );
		$first  = array();
		$known  = array();
		$goes   = false;
		$looked = null;
		$times  = array();
		foreach ( array_keys( $things ) as $key ) {
			$times[ $key ] = isset( $all[ $key ] ) ? $all[ $key ]['time'] : 0;
		}
		asort( $times ); // The oldest answers come first.
		foreach ( array_keys( $times ) as $key ) {
			$row = ( isset( $all[ $key ] ) ? $all[ $key ] : array() ) + array( 'page' => null, 'looked' => array(), 'time' => 0, 'end' => true, 'dark' => false );
			$age = time() - $row['time'];
			if ( $row['end'] && null !== $row['page'] && $age < 5 * MINUTE_IN_SECONDS ) {
				$look['seen'][ $key ] = $row['page']; // From a request that was stopped a moment ago.
				continue;
			}
			if ( $row['end'] && null === $row['page'] && ! $row['dark'] && $age < ( wp_doing_cron() ? 20 * HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS ) ) {
				$look['not'][ $key ] = 1;
				continue;
			}
			if ( null !== $row['page'] ) {
				$known[] = (int) $row['page'];
				continue;
			}
			$here   = $row['end'] || $age > WEEK_IN_SECONDS ? array() : $row['looked'];
			$goes   = $goes || $here;
			$looked = null === $looked ? $here : array_intersect( $looked, $here );
			if ( $things[ $key ][1] && ! in_array( (int) $things[ $key ][1], $here, true ) ) {
				$first[] = (int) $things[ $key ][1];
			}
		}
		$half  = (int) ( self::MAX / 2 );
		$first = array_slice( array_unique( $first ), 0, $half );
		$known = array_slice( array_unique( $known ), 0, $half );
		$pages = array_diff( self::pages( array() ), (array) $looked );
		// A search that came to its limit goes on first. Else it would open the same known pages in every round and come no further.
		$pages         = $goes ? array_merge( $first, $pages, $known ) : array_merge( $first, $known, $pages );
		$look['pages'] = array_slice( array_values( array_unique( $pages ) ), 0, self::MAX );
		return $look;
	}

	/**
	 * Read once which parts are named by other posts, for all parts together, and keep the place after every piece.
	 *
	 * @param bool  $new   Somebody wants it fresh. Without this an answer counts for 5 minutes.
	 * @param float $limit Seconds of work.
	 * @return bool False = the time of this request is up, ask again.
	 */
	public static function pass( $new = false, $limit = null ) {
		global $wpdb;
		$at  = self::parts();
		$age = time() - $at['time'];
		if ( $at['end'] && $age < 5 * MINUTE_IN_SECONDS && ( ! $new || wp_doing_cron() ) ) {
			return true;
		}
		if ( $at['full'] || $age > 2 * WEEK_IN_SECONDS ) { // Some checks come only once a week.
			$at = self::NONE;
		}
		if ( $at['end'] ) {
			$at = array( 'end' => false, 'seconds' => 0 ) + $at; // The last round came to its limit. This one goes on there.
		}
		$limit = null === $limit ? self::$work : $limit;
		$types = GuardNgin_Tools::seen_types( false, true );
		$ids   = array_intersect( $types, GuardNgin_Tools::LIBRARY );
		$ids   = $ids ? array_flip( array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_type IN ('" . implode( "','", array_map( 'esc_sql', $ids ) ) . "')" ) ) ) : array();
		if ( ! $ids && empty( $wpdb->last_error ) ) {
			$at = array( 'end' => true, 'full' => true ) + $at;
			self::store( $at );
			return true;
		}
		if ( ! $at['last'] ) {
			foreach ( self::widgets() as $text ) {
				self::note( $at, $ids, 0, '', $text );
			}
		}
		$sql = "SELECT ID, post_type, post_content FROM $wpdb->posts WHERE ID > %d AND ID <= %d AND post_status = 'publish' AND post_type IN ('" . implode( "','", array_map( 'esc_sql', $types ) ) . "') AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID LIMIT 50";
		do {
			$start = microtime( true );
			if ( null === $at['to'] ) {
				// The next 2000 posts, so that no question to the database reads a big website in one go.
				$at['to'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE ID > %d ORDER BY ID LIMIT 1 OFFSET 1999", $at['last'] ) );
			}
			$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $at['last'], $at['to'] ? $at['to'] : PHP_INT_MAX, '%' . $wpdb->esc_like( 'global_module="' ) . '%', '%' . $wpdb->esc_like( '"globalModule":' ) . '%', '%' . $wpdb->esc_like( ' id=' ) . '%', '%' . $wpdb->esc_like( 'wp:block {' ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- names of post types, escaped.
			foreach ( $rows as $row ) {
				$at['last'] = (int) $row->ID;
				GuardNgin_Tools::is_ours( $row ) && self::note( $at, $ids, (int) $row->ID, $row->post_type, $row->post_content );
			}
			if ( ! empty( $wpdb->last_error ) ) {
				$at['end'] = true;
			} elseif ( count( $rows ) < 50 ) {
				$at['end']  = ! $at['to'];
				$at['full'] = $at['end'];
				$at['last'] = $at['to'] ? $at['to'] : $at['last'];
				$at['to']   = null;
			}
			$at['seconds'] += microtime( true ) - $start;
			$at['end']      = $at['end'] || $at['seconds'] >= $limit;
			self::store( $at );
		} while ( ! $at['end'] && GuardNgin_Job::more() );
		return $at['end'];
	}

	/**
	 * The same for a step of a check. When the last request was stopped here, the step goes on with what is known.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return bool False = the time of this request is up, ask again.
	 */
	public static function ready( $job ) {
		if ( ! empty( $job->data['ready'] ) && 'yes' === $job->data['ready'] ) {
			return true;
		}
		if ( $job->tries > 1 ) {
			$at = self::parts();
			// An old answer that was complete says nothing about today.
			self::store( array( 'end' => true ) + ( $at['full'] && time() - $at['time'] > 5 * MINUTE_IN_SECONDS ? self::NONE : $at ) );
		}
		$is                 = self::pass( empty( $job->data['ready'] ) && $job->tries < 2 );
		$job->data['ready'] = $is ? 'yes' : 'begun';
		return $is;
	}

	/**
	 * Does a page show this part?
	 *
	 * @param int $id Part.
	 * @return int|null|false Page that has it for sure. 0 = something names it, but the page has to be found: a header, a footer, a widget, or a
	 *                        number in a shortcode that can mean something else. Null = nothing names it. False = nobody knows it yet.
	 */
	public static function used( $id ) {
		self::pass( false, 10 );
		$at = self::parts();
		$by = self::by( $at, $id );
		return $by ? ( $by[1] ? $by[0] : 0 ) : ( $at['full'] && ! $at['odd'] ? null : false );
	}

	/**
	 * The page to begin a search for this part with.
	 *
	 * @param int $id Part.
	 * @return int 0 = none.
	 */
	public static function first( $id ) {
		$by = self::by( self::parts(), $id );
		return $by ? $by[0] : 0;
	}

	/**
	 * What names a part? A saved part can stand in another one.
	 *
	 * @param array $at   Place of pass().
	 * @param int   $id   Part.
	 * @param array $been Parts on the way to here.
	 * @return array|null See note().
	 */
	private static function by( $at, $id, $been = array() ) {
		if ( isset( $at['by'][ $id ] ) ) {
			return $at['by'][ $id ];
		}
		$been[] = $id;
		foreach ( isset( $at['in'][ $id ] ) ? $at['in'][ $id ] : array() as $other ) {
			$by = in_array( $other, $been, true ) ? null : self::by( $at, $other, $been );
			if ( $by ) {
				return $by;
			}
		}
		return null;
	}

	/**
	 * Write down which parts a text names.
	 *
	 * @param array  $at   Place of pass(). by: part => page (0 = nobody can open it), is it sure, how good. in: part => saved parts that name it.
	 * @param array  $ids  Numbers of all parts, as keys.
	 * @param int    $post Where the text stands, 0 = in a widget.
	 * @param string $type Its kind.
	 * @param string $text Text.
	 */
	private static function note( &$at, $ids, $post, $type, $text ) {
		// As a part that many pages share, in Divi 4 and 5, and as a synced pattern. Then by its number in a shortcode, with all kinds of quotes.
		$sure = preg_match_all( '~global_module="(\d+)"|"globalModule":"?(\d+)|wp:block \{[^}]*?"ref":(\d+)~', $text, $m ) ? array_filter( array_merge( $m[1], $m[2], $m[3] ) ) : array();
		$odd  = preg_last_error();
		$else = preg_match_all( '~\sid=(?:\\\\?["\']|\\\\u0022|&quot;|&#\d+;|“|”|″)?(\d+)(?![\w-])~', $text, $m ) ? $m[1] : array();
		if ( $odd || preg_last_error() ) {
			$at['odd'] = true; // So nobody can say of any part that nothing names it.
		}
		$open = $type && GuardNgin_Tools::is_seen( $type );
		foreach ( array( 1 => $sure, 0 => $else ) as $is => $found ) {
			foreach ( array_unique( array_map( 'intval', $found ) ) as $id ) {
				if ( ! isset( $ids[ $id ] ) || $id === $post ) {
					continue;
				}
				if ( in_array( $type, GuardNgin_Tools::NAMED, true ) ) {
					$at['in'][ $id ] = array_slice( array_values( array_unique( array_merge( isset( $at['in'][ $id ] ) ? $at['in'][ $id ] : array(), array( $post ) ) ) ), 0, 5 );
					continue;
				}
				$good = ( $open ? 4 : 0 ) + 2 * $is + ( 'page' === $type ? 1 : 0 );
				if ( ! isset( $at['by'][ $id ] ) || $at['by'][ $id ][2] < $good ) {
					$at['by'][ $id ] = array( $open ? $post : 0, (bool) $is, $good );
				}
			}
		}
	}

	/**
	 * Texts of the widgets that the theme shows.
	 *
	 * @return array
	 */
	public static function widgets() {
		$out = array();
		foreach ( (array) get_option( 'sidebars_widgets', array() ) as $bar => $widgets ) {
			foreach ( 'wp_inactive_widgets' !== $bar && is_array( $widgets ) ? $widgets : array() as $widget ) {
				if ( ! is_string( $widget ) || ! preg_match( '~^(.+)-(\d+)$~', $widget, $m ) ) {
					continue;
				}
				$all = get_option( 'widget_' . $m[1] );
				$one = is_array( $all ) && isset( $all[ (int) $m[2] ] ) ? (array) $all[ (int) $m[2] ] : array();
				foreach ( array( 'text', 'content' ) as $field ) {
					if ( isset( $one[ $field ] ) && is_string( $one[ $field ] ) && '' !== $one[ $field ] ) {
						$out[] = $one[ $field ];
					}
				}
			}
		}
		return $out;
	}

	/**
	 * The pages to open, in this order: where it was the last time, the home page, pages (one for contact first), and the newest one of
	 * every other kind.
	 *
	 * @param array $first Pages to begin with, 0 = none.
	 * @return array Numbers, 0 = the home page.
	 */
	private static function pages( $first ) {
		global $wpdb;
		$list  = array_merge( array_filter( array_map( 'intval', $first ) ), array( 0 ) );
		$front = (int) get_option( 'page_on_front' );
		$types = GuardNgin_Tools::seen_types();
		foreach ( array_merge( array_intersect( array( 'page' ), $types ), array_diff( $types, array( 'page' ) ) ) as $type ) {
			$list = array_merge( $list, array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type = %s AND post_status = 'publish' AND post_password = '' AND ID <> %d ORDER BY post_name LIKE %s DESC, ID DESC LIMIT %d", $type, $front, '%contact%', 'page' === $type ? 3 : 1 ) ) ) );
		}
		return array_slice( array_values( array_unique( $list ) ), 0, self::MAX );
	}

	/**
	 * Open a page as a visitor, once in a request.
	 *
	 * @param int $page Page.
	 * @return string|null Its text. Null = no answer that says anything.
	 */
	private static function open( $page ) {
		if ( ! array_key_exists( $page, self::$html ) ) {
			$r                   = GuardNgin_Tools::get( self::url( $page ), array( 'timeout' => GuardNgin_Job::cap( 12 ) ) );
			self::$html[ $page ] = 200 === $r['code'] ? $r['body'] : ( in_array( $r['code'], array( 404, 410 ), true ) ? '' : null );
		}
		return self::$html[ $page ];
	}

	/**
	 * All answers.
	 *
	 * @return array
	 */
	private static function all() {
		$all = GuardNgin_Site::readonly() ? self::$memory : GuardNgin_Lock::fresh( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Keep answers, the newest ones only.
	 *
	 * @param array $rows Name => answer.
	 */
	private static function keep( $rows ) {
		if ( ! $rows ) {
			return;
		}
		$new = array();
		foreach ( $rows as $key => $row ) {
			$new[ $key ] = array( 'time' => time() ) + $row;
		}
		$all = array_slice( $new + self::all(), 0, max( self::KEEP, count( $new ) ), true );
		if ( GuardNgin_Site::readonly() ) {
			self::$memory = $all;
		} else {
			update_option( self::OPTION, $all, false );
		}
	}

	/**
	 * Place and answers of pass().
	 *
	 * @return array
	 */
	private static function parts() {
		$at = GuardNgin_Site::readonly() ? self::$parts : GuardNgin_Lock::fresh( self::PARTS, array() );
		return ( is_array( $at ) ? $at : array() ) + self::NONE;
	}

	/**
	 * Keep them.
	 *
	 * @param array $at Place.
	 */
	private static function store( $at ) {
		$at['time'] = time();
		if ( GuardNgin_Site::readonly() ) {
			self::$parts = $at;
		} else {
			update_option( self::PARTS, $at, false );
		}
	}
}
