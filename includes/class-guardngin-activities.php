<?php
/**
 * lane activity. The table of the Activity log.
 *
 * A table and not an option: a year of lines is too much to read and write as a whole. The number of a line only grows, so a copy at another place can
 * ask for what is new, and sees when something is missing. There is no function that empties it: whoever has taken over an account would use it first.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Activities
 */
class GuardNgin_Activities {

	/** Name of the table without its prefix, and of the option: v = its shape, since = when it was made. */
	const NAME = 'guardngin_activity';

	/** Shape of the table. */
	const SHAPE = 1;

	/** Days that a line is kept, and days that its internet address is. */
	const DAYS    = 365;
	const ADDRESS = 90;

	/** The same thing by the same person within this time is one line with a number. Wrong passwords are counted for a day. */
	const NEAR  = HOUR_IN_SECONDS;
	const WRONG = DAY_IN_SECONDS;

	/** So many old lines go at once, and so many times in a night. */
	const STEP  = 500;
	const TIMES = 20;

	/**
	 * Name of the table.
	 *
	 * @return string
	 */
	public static function table() {
		return $GLOBALS['wpdb']->prefix . self::NAME;
	}

	/**
	 * Since when does this website write it down?
	 *
	 * @return int 0 = not yet.
	 */
	public static function since() {
		$is = get_option( self::NAME );
		return is_array( $is ) && isset( $is['since'], $is['v'] ) && self::SHAPE === $is['v'] ? (int) $is['since'] : 0;
	}

	/**
	 * Make the table, when it is not there yet.
	 *
	 * @param bool $look Look if it is really there. A backup that came back can have the option and not the table.
	 * @return bool Is it there?
	 */
	private static function ready( $look = false ) {
		global $wpdb;
		if ( ! $look ) {
			$is = get_option( self::NAME );
			if ( self::since() || ( isset( $is['no'] ) && $is['no'] > time() - DAY_IN_SECONDS && $is['no'] <= time() ) ) {
				return (bool) self::since(); // The database has refused it today.
			}
		}
		$table = self::table();
		$there = static function () use ( $wpdb, $table ) {
			return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
		};
		if ( $look && self::since() && $there() ) {
			return true;
		}
		guardngin_load_checks();
		GuardNgin_Tools::make_table(
			"CREATE TABLE IF NOT EXISTS `$table` (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			time int(10) unsigned NOT NULL DEFAULT 0,
			last int(10) unsigned NOT NULL DEFAULT 0,
			n int(10) unsigned NOT NULL DEFAULT 1,
			user bigint(20) unsigned NOT NULL DEFAULT 0,
			login varchar(60) NOT NULL DEFAULT '',
			who varchar(10) NOT NULL DEFAULT '',
			act varchar(20) NOT NULL DEFAULT '',
			thing varchar(190) NOT NULL DEFAULT '',
			name varchar(190) NOT NULL DEFAULT '',
			more varchar(190) NOT NULL DEFAULT '',
			ip varchar(45) NOT NULL DEFAULT '',
			mail varchar(20) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY last (last),
			KEY who (who,last),
			KEY user (user,last)
			) " . $wpdb->get_charset_collate()
		);
		if ( ! $there() ) {
			self::since() || update_option( self::NAME, array( 'no' => time() ), false ); // It was there before: then it is only a short error.
			return false;
		}
		update_option( self::NAME, array( 'v' => self::SHAPE, 'since' => time() ), false );
		return true;
	}

	// ---------------------------------------------------------------- Write.

	/**
	 * Lines of one request. One question that writes: a new number for a line that is there, or all of them as new ones.
	 *
	 * @param array $lines See GuardNgin_Noted::add().
	 * @param bool  $other Is this another website of the network? It gets a table only when GuardNgin runs there too.
	 */
	public static function put( $lines, $other = false ) {
		global $wpdb;
		if ( $other && ! self::since() && ! isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ GUARDNGIN_BASENAME ] ) ) {
			return;
		}
		if ( ! $lines || ! self::ready() ) {
			return;
		}
		$table = self::table();
		$now   = time();
		foreach ( $lines as $k => $l ) {
			foreach ( array( 'login' => 60, 'thing' => 190, 'name' => 190, 'more' => 190 ) as $field => $long ) {
				$lines[ $k ][ $field ] = self::cut( $l[ $field ], $long );
			}
		}
		if ( 1 === count( $lines ) ) {
			$l  = reset( $lines );
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `$table` WHERE user = %d AND last >= %d AND act = %s AND who = %s AND thing = %s AND more = %s AND ip = %s ORDER BY last DESC LIMIT 1", $l['user'], $now - ( 'login-no' === $l['act'] ? self::WRONG : self::NEAR ), $l['act'], $l['who'], $l['thing'], $l['more'], $l['ip'] ) ); // phpcs:ignore WordPress.DB -- own table.
			if ( $id ) {
				$wpdb->query( $wpdb->prepare( "UPDATE `$table` SET n = n + %d, last = %d, name = %s WHERE id = %d", $l['n'], $now, $l['name'], $id ) ); // phpcs:ignore WordPress.DB
				return;
			}
		}
		if ( false === self::insert( $lines, $now ) ) {
			// An old table of letters has no signs such as an emoji. Better a line without its name than no line.
			foreach ( $lines as $k => $l ) {
				$lines[ $k ]['name'] = (string) preg_replace( '~[^\x20-\x7E]+~', '?', $l['name'] );
				$lines[ $k ]['more'] = (string) preg_replace( '~[^\x20-\x7E]+~', '?', $l['more'] );
			}
			self::insert( $lines, $now );
		}
	}

	/**
	 * New lines.
	 *
	 * @param array $lines Lines.
	 * @param int   $now   Time.
	 * @return int|bool False = the database did not take them.
	 */
	private static function insert( $lines, $now ) {
		global $wpdb;
		$rows = array();
		foreach ( $lines as $l ) {
			$rows[] = $wpdb->prepare( '( %d, %d, %d, %d, %s, %s, %s, %s, %s, %s, %s, %s )', $now, $now, $l['n'], $l['user'], $l['login'], $l['who'], $l['act'], $l['thing'], $l['name'], $l['more'], $l['ip'], $l['mail'] );
		}
		return $wpdb->query( 'INSERT INTO `' . self::table() . '` (time, last, n, user, login, who, act, thing, name, more, ip, mail) VALUES ' . implode( ', ', $rows ) ); // phpcs:ignore WordPress.DB -- prepared above.
	}

	/**
	 * Plain text, not longer than its place in the table.
	 *
	 * @param string $text Text.
	 * @param int    $long Letters.
	 * @return string
	 */
	private static function cut( $text, $long ) {
		// Only real tags: wp_strip_all_tags() would make "Price" out of "Price <100".
		$text = (string) preg_replace( array( '~<(script|style)\b[^>]*>.*?</\1\s*>~is', '~<!--.*?-->~s', '~</?[a-z][^<>]*>~i' ), '', (string) $text );
		$text = trim( (string) preg_replace( '~\s+~', ' ', html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) );
		return mb_strlen( $text, 'UTF-8' ) > $long ? mb_substr( $text, 0, $long - 3, 'UTF-8' ) . '...' : $text;
	}

	// ---------------------------------------------------------------- The nights.

	/** Lines that are too old go, in small steps, and before that their addresses. What one night does not do, the next one does. */
	public static function tidy() {
		global $wpdb;
		if ( ! self::ready( true ) ) {
			return;
		}
		$table = self::table();
		$old   = time() - self::DAYS * DAY_IN_SECONDS;
		$from  = time() - self::ADDRESS * DAY_IN_SECONDS;
		for ( $n = 0; $n < self::TIMES; $n++ ) {
			$gone = self::ids( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `$table` WHERE last < %d ORDER BY last LIMIT %d", $old, self::STEP ) ) ); // phpcs:ignore WordPress.DB
			$gone && $wpdb->query( "DELETE FROM `$table` WHERE id IN ($gone)" ); // phpcs:ignore WordPress.DB -- numbers.
			$bare = self::ids( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `$table` WHERE last < %d AND ip <> '' ORDER BY last LIMIT %d", $from, self::STEP ) ) ); // phpcs:ignore WordPress.DB
			$bare && $wpdb->query( "UPDATE `$table` SET ip = '' WHERE id IN ($bare)" ); // phpcs:ignore WordPress.DB -- numbers.
			if ( ! $gone && ! $bare ) {
				return;
			}
		}
	}

	/**
	 * Numbers for a question to the database.
	 *
	 * @param array $ids Numbers.
	 * @return string
	 */
	private static function ids( $ids ) {
		return implode( ',', array_map( 'intval', (array) $ids ) );
	}

	// ---------------------------------------------------------------- Read.

	/**
	 * Lines for the page, newest first.
	 *
	 * @param int    $since Only from this time on.
	 * @param array  $acts  Only these, empty = all.
	 * @param string $who   Only these people, empty = all.
	 * @param int    $before Only until this time, 0 = now.
	 * @param int    $most  How many.
	 * @return array Each with the fields of the table.
	 */
	public static function all( $since, $acts, $who, $before, $most ) {
		global $wpdb;
		if ( ! self::since() ) {
			return array();
		}
		$table = self::table();
		$where = self::where( $since, $acts, $who ) . ( $before ? $wpdb->prepare( ' AND last <= %d', $before ) : '' );
		$out   = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE $where ORDER BY last DESC, id DESC LIMIT %d", $most ) ) as $row ) { // phpcs:ignore WordPress.DB
			$row = (array) $row;
			foreach ( array( 'id', 'time', 'last', 'n', 'user' ) as $field ) {
				$row[ $field ] = (int) $row[ $field ];
			}
			$out[] = self::without( $row );
		}
		return $out;
	}

	/**
	 * Which lines. Never one that is too old, also when no night has taken it out yet.
	 *
	 * @param int    $since Only from this time on.
	 * @param array  $acts  Only these, empty = all.
	 * @param string $who   Only these people, empty = all.
	 * @return string SQL.
	 */
	private static function where( $since, $acts, $who ) {
		global $wpdb;
		$where = $wpdb->prepare( 'last >= %d', max( $since, time() - self::DAYS * DAY_IN_SECONDS ) );
		if ( $acts ) {
			$where .= $wpdb->prepare( ' AND act IN (' . implode( ',', array_fill( 0, count( $acts ), '%s' ) ) . ')', ...array_values( $acts ) ); // phpcs:ignore WordPress.DB
		}
		return $where . ( '' === $who ? '' : $wpdb->prepare( ' AND who = %s', $who ) );
	}

	/**
	 * A line without its internet address, when that is too old.
	 *
	 * @param array $row Line.
	 * @return array
	 */
	private static function without( $row ) {
		return ( $row['last'] < time() - self::ADDRESS * DAY_IN_SECONDS ? array( 'ip' => '' ) : array() ) + $row;
	}

	/**
	 * How many lines?
	 *
	 * @param int $since Only from this time on.
	 * @return int
	 */
	public static function count( $since ) {
		global $wpdb;
		return self::since() ? (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . self::table() . '` WHERE ' . self::where( $since, array(), '' ) ) : 0; // phpcs:ignore WordPress.DB -- prepared there.
	}

	/**
	 * Is there something older than this?
	 *
	 * @param int    $since Time.
	 * @param array  $acts  Only these, empty = all.
	 * @param string $who   Only these people, empty = all.
	 * @return bool
	 */
	public static function has_older( $since, $acts = array(), $who = '' ) {
		global $wpdb;
		return self::since() && $wpdb->get_var( 'SELECT id FROM `' . self::table() . '` WHERE ' . self::where( 0, $acts, $who ) . $wpdb->prepare( ' AND last < %d LIMIT 1', $since ) ); // phpcs:ignore WordPress.DB -- prepared there.
	}

	// ---------------------------------------------------------------- Personal data.

	/**
	 * Short sum of an email address: whoever asks for their data after their account was deleted is still found.
	 *
	 * @param string $email Address.
	 * @return string
	 */
	public static function sum( $email ) {
		return substr( wp_hash( 'guardngin-activity ' . strtolower( trim( (string) $email ) ) ), 0, 16 );
	}

	/**
	 * Numbers of the accounts with this address, also of those that are deleted.
	 *
	 * @param string $email Address.
	 * @return array Number of the user => can this account work in wp-admin now?
	 */
	private static function users( $email ) {
		global $wpdb;
		$out   = array();
		$table = self::table();
		foreach ( self::since() ? (array) $wpdb->get_col( $wpdb->prepare( "SELECT thing FROM `$table` WHERE mail = %s AND act = 'user-gone'", self::sum( $email ) ) ) : array() as $thing ) { // phpcs:ignore WordPress.DB
			$out[ (int) substr( $thing, 5 ) ] = false;
		}
		$user = get_user_by( 'email', $email );
		if ( $user ) {
			$out[ (int) $user->ID ] = GuardNgin_Quiet::load( 'noted' ) && GuardNgin_Noted::enters( $user );
		}
		unset( $out[0] );
		return self::since() ? $out : array();
	}

	/**
	 * For "Export Personal Data" of WordPress: what this person did, and what was done with their account. Not who did that.
	 *
	 * @param string $email Address.
	 * @param int    $page  Part.
	 * @return array data, done.
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$out   = array();
		$rows  = array();
		$table = self::table();
		$users = array_keys( self::users( $email ) );
		if ( $users ) {
			$things = implode( ',', array_map( static function ( $id ) {
				return "'user:" . (int) $id . "'";
			}, $users ) );
			$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE (user IN (" . self::ids( $users ) . ") OR thing IN ($things)) AND last >= %d ORDER BY id LIMIT %d OFFSET %d", time() - self::DAYS * DAY_IN_SECONDS, self::STEP, self::STEP * ( max( 1, (int) $page ) - 1 ) ) ); // phpcs:ignore WordPress.DB -- numbers.
		}
		require_once GUARDNGIN_DIR . 'admin/class-guardngin-activity-page.php';
		foreach ( $rows as $row ) {
			$row  = self::without( (array) $row );
			$data = array( array( 'name' => 'Date', 'value' => wp_date( 'Y-m-d H:i', (int) $row['last'] ) ), array( 'name' => 'What', 'value' => GuardNgin_Activity_Page::title( $row ) ) );
			'' === $row['ip'] || $data[] = array( 'name' => 'Internet address', 'value' => $row['ip'] );
			$out[] = array( 'group_id' => 'guardngin-activity', 'group_label' => 'Activity log', 'item_id' => 'guardngin-activity-' . (int) $row['id'], 'data' => $data );
		}
		return array( 'data' => $out, 'done' => count( $rows ) < self::STEP );
	}

	/**
	 * For "Erase Personal Data" of WordPress. No line ever goes: somebody who has taken over an account could clean up behind them with it. While the
	 * account can work in wp-admin everything stays, and WordPress shows why. After that the name and the addresses go, and the lines have only the
	 * number of the account.
	 *
	 * @param string $email Address.
	 * @return array items_removed, items_retained, messages, done.
	 */
	public static function erase( $email ) {
		global $wpdb;
		$say   = array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
		$table = self::table();
		foreach ( self::users( $email ) as $id => $works ) {
			if ( $works ) {
				if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `$table` WHERE user = %d LIMIT 1", $id ) ) ) { // phpcs:ignore WordPress.DB
					$say['items_retained'] = true;
					$say['messages'][]     = 'The Activity log of GuardNgin stays as long as this account can change the website. Each line goes after a year, its internet address after ' . self::ADDRESS . ' days.';
				}
				continue;
			}
			$n = (int) $wpdb->query( $wpdb->prepare( "UPDATE `$table` SET login = '', ip = '' WHERE user = %d", $id ) ) + (int) $wpdb->query( $wpdb->prepare( "UPDATE `$table` SET name = '', mail = '' WHERE thing = %s", 'user:' . $id ) ); // phpcs:ignore WordPress.DB

			$say['items_removed'] = $say['items_removed'] || $n > 0;
		}
		return $say;
	}
}
