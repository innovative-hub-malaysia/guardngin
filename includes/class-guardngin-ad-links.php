<?php
/**
 * Do links of advertisements open? Google Ads and others put the name of a campaign into the address, and such a name often has | or ~
 * in it: ?utm_campaign=Brand | Search. The rules "6G" and some firewalls of hosting companies refuse every address with such a sign. The
 * client pays for the click, and the visitor gets an error. The rules stay, because the same part stops real attacks: the names of the
 * campaigns have to change. Only our team can do that, or switch the rule off.
 *
 * The firewall of All-In-One Security keeps a line for every visit that it refuses: the time and the name of the rule, not the address. So
 * GuardNgin can see that nobody was refused, and then there is nothing to do. When somebody was refused, it can also have been an attacker.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Ad_Links
 */
class GuardNgin_Ad_Links {

	/** Id of the point. */
	const ID = 'security-ad-links';

	/** Option: when GuardNgin itself asked with such an address. Its own questions stand in the log of the firewall too. */
	const OWN = 'guardngin_ad_links';

	/** So many days without a refused visit, and the point goes away. */
	const DAYS = 7;

	/** More lines are not read. */
	const MOST = 1000;

	/**
	 * Ask the own home page once with such a link. The caller knows that it opens without.
	 *
	 * @return array Items.
	 */
	public static function points() {
		$t     = 'GuardNgin_Tools';
		$start = time();
		// The second part goes past the page cache: a visitor can come when the page is not in it.
		$r = $t::get( home_url( '/?utm_campaign=a%20%7C%20b&guardngin=' . wp_rand( 1000, 99999999 ) ), array( 'timeout' => 8 ) );
		if ( ! in_array( $r['code'], array( 403, 406 ), true ) ) {
			return array(
				200 === $r['code']
					? $t::item( self::ID, 'ok', 'Advertisement links with | or ~ work' )
					: $t::item( self::ID, 'info', 'It could not be checked whether advertisement links work', 'GuardNgin asked for the home page with ?utm_campaign=a|b in its address: it ' . $t::answer( $r ) . '.' ) + array( 'unknown' => 'try' ),
			);
		}
		self::own( $start );
		$log   = self::refused( $start );
		$names = 'Names of campaigns use only letters, numbers, - and _';
		if ( $log && ! $log['n'] ) {
			return array( $t::item( self::ID, 'ok', 'Advertisement links with | or ~: no visit was refused', 'The firewall of All-In-One Security refuses such addresses, because attackers use these signs. In the last ' . self::DAYS . ' days it refused ' . ( $log['bots'] ? 'only robots for that, ' . $log['bots'] . ' times' : 'nobody for that' ) . '. ' . $names . ', then it stays like that.' ) );
		}
		$say = 'The home page opens, but ' . home_url( '/?utm_campaign=a|b' ) . ' gets error ' . $r['code'] . '. Google Ads and others put the names of campaigns there. So a visitor who clicks on such an advertisement gets an error, and the click costs money. ';
		$say .= $log
			? 'In the last ' . self::DAYS . ' days the firewall of All-In-One Security refused visits because of their address: ' . ( $log['n'] >= self::MOST ? 'more than ' : '' ) . $log['n'] . ', the last one on ' . wp_date( 'j F Y, H:i', $log['last'] ) . '. It does not keep the address, so some or all of them can be attackers. '
			: 'It is a firewall of the hosting company or of a plugin, and GuardNgin cannot see here whether it refused a visitor. ';
		$say .= 'Look at the names of the campaigns in Google Ads and Meta. ' . $names . ': change the others, or tell it to whoever makes the advertisements. The firewall stays on, because the same rule stops attacks. ';
		$say .= $log ? 'This goes away by itself when no visit was refused for ' . self::DAYS . ' days. All names are right already? Then say that it is all right.' : 'All names are right? Then say that it is all right.';
		return array( $t::item( self::ID, 'ask', 'Advertisement links with | or ~ are refused', $say ) + array( 'who' => 'team' ) + GuardNgin_Ignored::exact( array( $r['code'] ) ) );
	}

	/**
	 * GuardNgin itself asked with an address that the firewall refuses.
	 *
	 * @param int $start When it asked. It has the answer now.
	 */
	public static function own( $start ) {
		$all   = array_filter( (array) get_option( self::OWN, array() ), static function ( $one ) {
			return is_array( $one ) && isset( $one[1] ) && $one[1] > time() - ( self::DAYS + 1 ) * DAY_IN_SECONDS;
		} );
		$all[] = array( (int) $start, time() );
		update_option( self::OWN, array_slice( array_values( $all ), -100 ), false );
	}

	/**
	 * How many visits has the firewall of All-In-One Security refused because of what stands behind the question mark?
	 *
	 * @param int $start When GuardNgin asked just now. That question has to stand in the log, or the log does not work.
	 * @return array|null n and last, without robots (bots), the questions of GuardNgin and the people who work on the website. Null = nobody knows.
	 */
	private static function refused( $start ) {
		global $wpdb;
		$table = $wpdb->base_prefix . 'aiowps_audit_log';
		$was   = $wpdb->suppress_errors( true );
		$from  = time() - self::DAYS * DAY_IN_SECONDS;
		$like  = '%"Block query strings"%';
		$rows  = (array) $wpdb->get_col( $wpdb->prepare( "SELECT created FROM `$table` WHERE event_type = 'rule_triggered' AND created > %d AND details LIKE %s ORDER BY id DESC LIMIT %d", time() - self::DAYS * DAY_IN_SECONDS, '%"Block query strings"%', self::MOST + 100 ) ); // phpcs:ignore WordPress.DB
		// Whoever works on the website from the same address tried it out, and is no visitor. Only an administrator changes plugins and themes: a
		// customer with an account stays a visitor.
		$us = (array) $wpdb->get_col( $wpdb->prepare( "SELECT created FROM `$table` WHERE event_type = 'rule_triggered' AND created > %d AND details LIKE %s AND ip <> '' AND ip IN ( SELECT ip FROM `$table` WHERE username <> '' AND ( event_type LIKE 'plugin%%' OR event_type LIKE 'theme%%' ) )", time() - self::DAYS * DAY_IN_SECONDS, '%"Block query strings"%' ) ); // phpcs:ignore WordPress.DB
		// Robots try many addresses: more than twice with such a sign, or something else too that the firewall refuses. A person clicks once, and perhaps again.
		$rule   = "event_type = 'rule_triggered' AND created > %d AND details LIKE %s";
		$robots = (array) $wpdb->get_col( $wpdb->prepare( "SELECT created FROM `$table` WHERE $rule AND ip <> '' AND ( ip IN ( SELECT ip FROM `$table` WHERE $rule GROUP BY ip HAVING COUNT(*) > 2 ) OR ip IN ( SELECT ip FROM `$table` WHERE event_type = 'rule_triggered' AND created > %d AND details NOT LIKE %s ) )", $from, $like, $from, $like, $from, $like ) ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $was );
		$rows = array_map( 'intval', $rows );
		if ( ! $rows || max( $rows ) < $start ) {
			return null; // No such table, no log, or another firewall has refused it.
		}
		$own  = (array) get_option( self::OWN, array() );
		$rows = array_filter( array_diff( $rows, array_map( 'intval', $us ) ), static function ( $time ) use ( $own ) {
			foreach ( $own as $one ) {
				if ( $time >= $one[0] && $time <= $one[1] ) {
					return false;
				}
			}
			return true;
		} );
		$all  = count( $rows );
		$rows = array_diff( $rows, array_map( 'intval', $robots ) );
		return array(
			'bots' => $all - count( $rows ),
			'n'    => min( self::MOST, count( $rows ) ),
			'last' => $rows ? max( $rows ) : 0,
		);
	}
}
