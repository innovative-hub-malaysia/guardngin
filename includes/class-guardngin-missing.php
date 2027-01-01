<?php
/**
 * Addresses that visitors do not find: which ones are worth a look?
 *
 * Nearly all of them are robots that try names, programs, and somebody who wrote an address wrong once. GuardNgin ignores these by itself.
 * A point comes only when enough real browsers asked, on enough days, and from enough places. Everything else is in the list on the page of
 * the redirects, each with the reason why it is ignored. So a person can see what GuardNgin decided.
 *
 * The addresses come from the own list (GuardNgin_Redirect_Care), or from the one of the plugin Redirection as long as that is at work.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Missing
 */
class GuardNgin_Missing {

	/** A point only when all three are true in the last 30 days: visits of real browsers, different days, different visitors. */
	const VISITS   = 10;
	const DAYS     = 3;
	const VISITORS = 3;

	/**
	 * The own list knows nothing about visitors, so it cannot tell one from another. There only so many visits of one day count: a browser
	 * that asks again and again does not fill it.
	 */
	const A_DAY = 4;

	/** So many lines are shown, the newest first. What is worth a look is always among them. */
	const ROWS = 200;

	/** What GuardNgin thinks of an address. */
	const OURS    = 'for Innovative Hub';
	const DONE    = 'has a redirect now';
	const BACK    = 'is there again';
	const REFUSED = 'ignored: a person said no';
	const OVER    = 'ignored: nobody asked for a week';

	/** When the database gave no answer. Title and detail. */
	const BLIND = array( 'The list of addresses that visitors do not find could not be read', 'The database gave no answer. GuardNgin looks again next night.' );

	/**
	 * Why does nobody need to look at this address?
	 *
	 * @param object $row old, n = visits of browsers, most = those that count, days, visitors (null = not known), robots, programs.
	 * @return string Empty = it is worth a look.
	 */
	public static function why( $row ) {
		$one = static function ( $n, $word ) {
			return 'ignored: only ' . $n . ' ' . $word . ( 1 === $n ? '' : 's' );
		};
		if ( GuardNgin_Redirects::is_guess( $row->old ) ) {
			return 'ignored: a guessed name';
		}
		if ( ! $row->n ) {
			// The third: it named itself as the page before, or somebody came from the dashboard.
			return $row->robots ? 'ignored: a robot' : ( $row->programs ? 'ignored: a program' : 'ignored: no real visit' );
		}
		if ( $row->days < self::DAYS ) {
			return $one( $row->days, 'day' );
		}
		if ( $row->n < self::VISITS ) {
			return $one( $row->n, 'visit' );
		}
		if ( $row->most < self::VISITS ) {
			return 'ignored: nearly all on one day';
		}
		return null !== $row->visitors && $row->visitors < self::VISITORS ? $one( $row->visitors, 'visitor' ) : '';
	}

	/**
	 * The list for a person: what is worth a look, and the newest others. The newest first.
	 *
	 * @return array|null Objects as in why(), with k, last (day) and say = what GuardNgin thinks. Null = the list could not be read.
	 */
	public static function all() {
		$other = '' !== GuardNgin_Redirect_Move::here();
		$rows  = $other ? self::redirection() : GuardNgin_Redirect_Care::all( self::ROWS );
		if ( null === $rows ) {
			return null;
		}
		$done = $other ? self::redirected() : array();
		foreach ( $rows as $row ) {
			if ( ! isset( $row->say ) ) {
				$why      = self::why( $row );
				$row->say = self::leads( $row->old, $done ) ? self::DONE : ( $why ? $why : ( GuardNgin_Redirect_Care::is_there( GuardNgin_Redirects::parts( $row->old )[0] ) ? self::BACK : self::OURS ) );
			}
		}
		return $rows;
	}

	// ---------------------------------------------------------------- The list of the plugin Redirection.

	/**
	 * A visit of a real browser, as a condition of MySQL. Without a percent sign.
	 *
	 * Not one that names the address itself as the page before: robots do that, a browser does not. And not one from the dashboard.
	 *
	 * @return string
	 */
	public static function browser() {
		$hosts = array();
		foreach ( array( home_url(), site_url() ) as $url ) {
			$host    = preg_replace( '~^www\.~', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
			$hosts[] = esc_sql( $host );
			$hosts[] = esc_sql( 'www.' . $host );
		}
		$from = "SUBSTRING_INDEX(COALESCE(referrer, ''), '?', 1)";
		$path = "TRIM(TRAILING '/' FROM SUBSTRING($from, LOCATE('/', CONCAT($from, '/'), 9)))";
		$host = "SUBSTRING_INDEX(SUBSTRING_INDEX($from, '/', 3), '/', -1)";
		return 'NOT ' . self::robot() . ' AND NOT ' . self::program() . " AND NOT ( SUBSTRING_INDEX($host, ':', 1) IN ( '" . implode( "', '", array_unique( $hosts ) ) . "' ) AND ( LOCATE('/wp-admin/', $from) > 0 OR ( $path <> '' AND $path = TRIM(TRAILING '/' FROM SUBSTRING_INDEX(url, '?', 1)) ) ) )";
	}

	/**
	 * A visit of something that says itself that it is a robot, as a condition of MySQL.
	 *
	 * @return string
	 */
	private static function robot() {
		return "( REPLACE(LOWER(COALESCE(agent, '')), 'cubot', '') REGEXP '" . GuardNgin_Redirects::ROBOT . "' )";
	}

	/**
	 * A visit of anything else that is no browser, as a condition of MySQL.
	 *
	 * @return string
	 */
	private static function program() {
		return "( NOT ( COALESCE(agent, '') REGEXP '" . GuardNgin_Redirects::BROWSER . "' ) OR LOWER(COALESCE(agent, '')) REGEXP '" . GuardNgin_Redirects::PROGRAM . "' )";
	}

	/**
	 * Table of the plugin Redirection with the addresses that were not found.
	 *
	 * @return string Empty when it is not there.
	 */
	public static function table() {
		global $wpdb;
		$table = $wpdb->prefix . 'redirection_404';
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ? $table : '';
	}

	/**
	 * Its addresses of the last 30 days. Visitors are counted by the database: no address of a visitor comes out of it.
	 *
	 * In two steps. To ask whether a visit is a browser costs the database much more than everything else. So it first says which addresses
	 * can be in the list at all, and then looks only at the visits of these.
	 *
	 * @param bool $worth Only those that are worth a look.
	 * @return array|null Objects, see all(), the newest first, and the most visits first with $worth. Null = the database gave no answer.
	 */
	public static function redirection( $worth = false ) {
		global $wpdb;
		$table = self::table();
		if ( ! $table ) {
			return array();
		}
		$from = " FROM `$table` WHERE created > NOW() - INTERVAL 30 DAY AND " . GuardNgin_Own_Visit::none_in( $table );
		$name = "LEFT(SUBSTRING_INDEX(url, '?', 1), 200)";
		// Everything that can be worth a look, also when it is not among the newest.
		$often = self::names( "SELECT $name u" . $from . ' GROUP BY u HAVING COUNT(*) >= ' . self::VISITS . ' AND COUNT(DISTINCT DATE(created)) >= ' . self::DAYS . ' ORDER BY COUNT(*) DESC LIMIT 1000' );
		$new   = $worth ? array() : self::names( "SELECT $name u" . $from . ' GROUP BY u ORDER BY MAX(created) DESC LIMIT 1000' );
		if ( null === $often || null === $new ) {
			return null;
		}
		$new = array_slice( $new, 0, self::ROWS, true );
		if ( ! $often && ! $new ) {
			return array();
		}
		$is   = self::browser();
		$tell = GuardNgin_Own_Visit::tells( $table );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB
			"SELECT $name u, SUM(IF($is, 1, 0)) n, COUNT(DISTINCT IF($is, DATE(created), NULL)) days, COUNT(DISTINCT IF($is, NULLIF(ip, ''), NULL)) visitors, SUM(IF(" . self::robot() . ', 1, 0)) robots, SUM(IF(' . self::program() . ', 1, 0)) programs, MAX(created) last'
			. $from . " AND $name IN ( '" . implode( "', '", array_map( 'esc_sql', $often + $new ) ) . "' ) GROUP BY u ORDER BY " . ( $worth ? 'n DESC' : 'last DESC' )
		);
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		$out  = array();
		$left = self::ROWS;
		foreach ( $rows as $r ) {
			$row = (object) array(
				'k'        => md5( $r->u ),
				'old'      => (string) $r->u,
				'n'        => (int) $r->n,
				'most'     => (int) $r->n,
				'days'     => (int) $r->days,
				// Redirection can be told not to keep who it was. Then nobody knows how many they were.
				'visitors' => $tell && (int) $r->visitors ? (int) $r->visitors : null,
				'robots'   => (int) $r->robots,
				'programs' => (int) $r->programs,
				'last'     => substr( $r->last, 0, 10 ),
				'outside'  => false,
			);
			if ( ! GuardNgin_Redirects::is_scan( $row->old ) && ( '' === self::why( $row ) ? $left-- > 0 : isset( $new[ strtolower( $row->old ) ] ) ) ) {
				$out[] = $row;
			}
		}
		for ( $i = count( $out ) - 1; $i >= 0 && count( $out ) > self::ROWS; $i-- ) {
			if ( '' !== self::why( $out[ $i ] ) ) {
				unset( $out[ $i ] );
			}
		}
		return array_values( $out );
	}

	/**
	 * Addresses out of the database, without scans.
	 *
	 * @param string $sql Question with one column.
	 * @return array|null In small letters, as the database compares them => address. Null = no answer.
	 */
	private static function names( $sql ) {
		global $wpdb;
		$all = $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB
		if ( ! is_array( $all ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		$out = array();
		foreach ( $all as $one ) {
			if ( ! GuardNgin_Redirects::is_scan( (string) $one ) ) {
				$out[ strtolower( (string) $one ) ] = (string) $one;
			}
		}
		return $out;
	}

	/**
	 * Redirects in the plugin Redirection. Its patterns are not in it.
	 *
	 * @return array Address, see bare() => redirects as in the own list, or true for one that GuardNgin cannot read.
	 */
	private static function redirected() {
		global $wpdb;
		$out = array();
		$set = (array) get_option( 'redirection_options', array() );
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM `' . $wpdb->prefix . "redirection_items` WHERE status = 'enabled' AND regex = 0 LIMIT 5000" ) as $item ) { // phpcs:ignore WordPress.DB
			$row                                = property_exists( $item, 'match_data' ) ? GuardNgin_Redirect_Move::convert( $item, $set ) : true;
			$out[ self::bare( $item->url ) ][] = is_object( $row ) ? $row : true;
		}
		return $out;
	}

	/**
	 * Does one of them lead on from this address? In Redirection it can be a setting that the slash at the end and capital letters count.
	 *
	 * @param string $old  Address.
	 * @param array  $done See redirected().
	 * @return bool
	 */
	private static function leads( $old, $done ) {
		$key = self::bare( $old );
		foreach ( isset( $done[ $key ] ) ? $done[ $key ] : array() as $row ) {
			if ( true === $row || GuardNgin_Redirects::fits( $row, GuardNgin_Redirects::parts( $old )[0], '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * An address to compare: without its query, the slash at the end, and capital letters.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function bare( $url ) {
		return GuardNgin_Redirects::key( GuardNgin_Redirects::parts( $url )[0] );
	}
}
