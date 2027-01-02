<?php
/**
 * Lists of WP Rocket with complete addresses: which fonts, pictures and styles a page needs first.
 *
 * WP Rocket keeps them in tables of its own, and "Clear cache" does not touch these. A list that was made while the website still
 * used http keeps its addresses with http. Then a page with https asks the browser for a font over http, and the browser refuses it.
 *
 * The tables belong to WP Rocket. GuardNgin only reads them, and WP Rocket empties them itself, with its own call. It makes the lists
 * new when the pages are opened again. Where that call is missing, the tables stay as they are, and a point says so.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-clock.php';

// Loaded late: in the request that updates GuardNgin itself, the version of before has started and does not know it.
require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Rocket_Lists
 */
class GuardNgin_Rocket_Lists {

	/** Tables without the prefix of the website => columns with addresses, and who in WP Rocket empties the table. */
	const TABLES = array(
		'wpr_above_the_fold'              => array( array( 'url', 'lcp', 'viewport' ), 'performance_hints_admin_controller' ),
		'wpr_lazy_render_content'         => array( array( 'url', 'below_the_fold' ), 'performance_hints_admin_controller' ),
		'wpr_preload_fonts'               => array( array( 'url', 'fonts' ), 'performance_hints_admin_controller' ),
		'wpr_preconnect_external_domains' => array( array( 'url', 'domains' ), 'performance_hints_admin_controller' ),
		// The CSS itself is in files, and the table says of which address it is.
		'wpr_rucss_used_css'              => array( array( 'url' ), 'rucss_admin_subscriber' ),
	);

	/** The calls of WP Rocket. The first one does not empty the table for the reduced CSS. */
	const CALLS = array(
		'performance_hints_admin_controller' => 'truncate_tables',
		'rucss_admin_subscriber'             => 'truncate_used_css',
	);

	/** Option: how often the fix has started here, when the last time was, and did it work? The log of all fixes forgets its oldest lines. */
	const STATE = 'guardngin_rocket_lists';

	/**
	 * Are the addresses back, WP Rocket finds them in the pages, and emptying the tables does not help. It also costs something: WP Rocket
	 * makes the reduced CSS of all pages again. So it is tried once more after so many days, and then never again by itself.
	 */
	const DAYS  = 30;
	const TIMES = 2;

	/** Did the database refuse a question of old()? @var bool */
	private static $blind = false;

	/**
	 * The tables of WP Rocket that are here and in use.
	 *
	 * @return array Name with prefix => see TABLES.
	 */
	private static function tables() {
		global $wpdb;
		self::$blind = false;
		if ( ! function_exists( 'rocket_clean_domain' ) ) {
			return array(); // WP Rocket does not work here, so nobody reads its tables.
		}
		// Is "Remove unused CSS" on? With a licence that has ended, WP Rocket says no, whatever the setting says. Then it does not empty that table.
		$set  = (array) get_option( 'wp_rocket_settings', array() );
		$css  = ! empty( $set['remove_unused_css'] ) && ( ! function_exists( 'get_rocket_option' ) || get_rocket_option( 'remove_unused_css' ) );
		$here = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'wpr_' ) . '%' ) );
		$out  = array();
		// An answer that is missing is no "nothing found".
		self::$blind = '' !== (string) $wpdb->last_error;
		foreach ( self::TABLES as $name => $what ) {
			if ( in_array( $wpdb->prefix . $name, $here, true ) && ( 'rucss_admin_subscriber' !== $what[1] || $css ) ) {
				$out[ $wpdb->prefix . $name ] = $what;
			}
		}
		return $out;
	}

	/**
	 * How many entries have an address of this website that is wrong now: with http on a website with https, and after Undo with https on
	 * one with http? An entry that WP Rocket still works on does not count: it stays when the table is emptied, and gets its addresses later.
	 *
	 * @param array $hosts Names of the website.
	 * @return array Who in WP Rocket empties them => number.
	 */
	private static function old( $hosts ) {
		global $wpdb;
		$like = array();
		$not  = GuardNgin_Https::is_on() ? 'http' : 'https';
		foreach ( $hosts as $host ) {
			$like[] = '%' . $wpdb->esc_like( $not . '://' . $host ) . '%';
			$like[] = '%' . $wpdb->esc_like( $not . ':\\/\\/' . $host ) . '%';
		}
		$out = array();
		foreach ( self::tables() as $table => $what ) {
			$all  = (array) $wpdb->get_col( "SHOW COLUMNS FROM `$table`" ); // phpcs:ignore WordPress.DB.PreparedSQL -- own prefix.
			$ask  = array();
			$args = array();

			self::$blind = self::$blind || '' !== (string) $wpdb->last_error;
			foreach ( array_intersect( $what[0], $all ) as $column ) {
				foreach ( $like as $text ) {
					$ask[]  = "`$column` LIKE %s";
					$args[] = $text;
				}
			}
			if ( ! $ask || ! in_array( 'status', $all, true ) ) {
				continue;
			}
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$table` WHERE status = 'completed' AND ( " . implode( ' OR ', $ask ) . ' )', $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- names from the list above.
			self::$blind = self::$blind || '' !== (string) $wpdb->last_error;
			if ( $n ) {
				$out[ $what[1] ] = $n + ( isset( $out[ $what[1] ] ) ? $out[ $what[1] ] : 0 );
			}
		}
		return $out;
	}

	/**
	 * The call of WP Rocket that empties some of its tables.
	 *
	 * @param string $name See CALLS.
	 * @return callable|null Null = this version does not have it.
	 */
	private static function own( $name ) {
		try {
			$box = apply_filters( 'rocket_container', null );
			$own = is_object( $box ) && method_exists( $box, 'has' ) && $box->has( $name ) ? $box->get( $name ) : null;
			return is_object( $own ) && is_callable( array( $own, self::CALLS[ $name ] ) ) ? array( $own, self::CALLS[ $name ] ) : null;
		} catch ( Throwable $e ) {
			GuardNgin_Quiet::log( $e->getMessage(), $e->getFile(), $e->getLine() );
			return null;
		}
	}

	/**
	 * The addresses of the website are other ones now: WP Rocket empties the tables that still have the old ones, and no others. The saved
	 * pages must be cleared after this.
	 *
	 * @param array $hosts Names of the website.
	 */
	public static function clear( $hosts ) {
		foreach ( array_keys( self::old( $hosts ) ) as $name ) {
			$own = self::own( $name );
			try {
				$own && call_user_func( $own );
			} catch ( Throwable $e ) {
				GuardNgin_Quiet::log( $e->getMessage(), $e->getFile(), $e->getLine() );
			}
		}
	}

	/**
	 * Is a call missing that empties these entries?
	 *
	 * @param array $old See old().
	 * @return bool
	 */
	private static function is_older( $old ) {
		return count( array_filter( array_map( array( __CLASS__, 'own' ), array_keys( $old ) ) ) ) < count( $old );
	}

	/**
	 * What had to stay after a change of the addresses, for its message.
	 *
	 * @param array $hosts Names of the website.
	 * @return string Empty = nothing.
	 */
	public static function left( $hosts ) {
		$old = self::old( $hosts );
		return $old && self::is_older( $old ) ? ' WP Rocket still has old addresses with http in its own tables: ' . array_sum( $old ) . '. This version of it has no call that empties them, so GuardNgin left them alone. Update WP Rocket.' : '';
	}

	/**
	 * The point, for a website whose addresses start with https.
	 *
	 * @param array $hosts Names of the website.
	 * @return array Items.
	 */
	public static function point( $hosts ) {
		$t   = 'GuardNgin_Tools';
		$old = self::old( $hosts );
		$n   = array_sum( $old );
		if ( ! $n ) {
			return array();
		}
		$id  = 'security-https-rocket';
		$say = 'They are in its own tables, from the time before https: which fonts and files a page needs first. A browser refuses such a font. ';
		if ( self::is_older( $old ) ) {
			return array( $t::item( $id, 'info', 'This WP Rocket keeps old addresses with http: ' . $n, $say . 'This version of WP Rocket has no call that empties them all, so GuardNgin leaves them alone. Update WP Rocket. After that GuardNgin does it by itself.' ) + array( 'who' => 'team' ) );
		}
		$was = self::tried();
		if ( $was['n'] >= self::TIMES || ( $was['ok'] && $was['time'] > time() - self::DAYS * DAY_IN_SECONDS ) ) {
			$when = ( 1 === $was['n'] ? 'once, on ' : $was['n'] . ' times, the last time on ' ) . wp_date( 'Y-m-d', $was['time'] );
			$end  = $was['n'] >= self::TIMES ? ' GuardNgin does not do it again by itself, because WP Rocket then makes the CSS of all pages new.' : '';
			return array(
				$was['ok']
					? $t::item( $id, 'info', 'WP Rocket saves old addresses with http again: ' . $n, 'GuardNgin let WP Rocket empty its tables ' . $when . ', and these addresses are there again. So they are still in a page, a setting or a style, and WP Rocket finds them there: see "Old addresses with http".' . $end ) + array( 'who' => 'team' )
					: $t::item( $id, 'info', 'WP Rocket keeps old addresses with http: ' . $n, 'GuardNgin asked WP Rocket ' . $when . ', to empty its tables, and that did not come to an end.' . $end . ' A person can: in the menu of WP Rocket at the top, "Clear Used CSS" and "Clear Priority Elements".' ) + array( 'who' => 'team' ),
			);
		}
		return array( $t::item( $id, 'fix', 'WP Rocket still uses old addresses with http: ' . $n, $say . 'GuardNgin lets WP Rocket empty these tables and clears the saved pages. WP Rocket fills them again by itself. It does this by itself in the next night.', 'rocket-lists' ) );
	}

	/**
	 * How often the fix has started here.
	 *
	 * @return array n, time = the last one, ok = were the tables empty after it?
	 */
	private static function tried() {
		$was = get_option( self::STATE );
		return array(
			'n'    => is_array( $was ) && isset( $was['n'] ) ? (int) $was['n'] : 0,
			'time' => is_array( $was ) && isset( $was['time'] ) ? (int) $was['time'] : 0,
			'ok'   => is_array( $was ) && ! empty( $was['ok'] ),
		);
	}

	/**
	 * Let WP Rocket empty its tables, and clear the saved pages that were made with them. Nothing at all happens when there is nothing to
	 * empty, or when this WP Rocket cannot do it.
	 *
	 * @param array $hosts Names of the website.
	 * @return array ok, message, later.
	 */
	public static function fix( $hosts ) {
		$old = self::old( $hosts );
		$n   = array_sum( $old );
		if ( self::$blind ) {
			return array( 'ok' => false, 'message' => 'The database did not answer, so GuardNgin does not know the addresses in the tables of WP Rocket. Nothing was changed.', 'later' => 1 );
		}
		if ( ! $n ) {
			return array( 'ok' => true, 'message' => 'WP Rocket has no old addresses with http in its tables. Nothing was changed.' );
		}
		if ( self::is_older( $old ) ) {
			return array( 'ok' => false, 'message' => 'WP Rocket has old addresses with http in its own tables: ' . $n . '. This version of it has no call that empties them all. Nothing was changed. Update WP Rocket.', 'later' => self::DAYS );
		}
		// Counted before the work: when PHP is stopped in the middle again and again, this ends too.
		$try = array( 'n' => self::tried()['n'] + 1, 'time' => time(), 'ok' => false );
		update_option( self::STATE, $try, false );
		// The pages have the old addresses too. When PHP stops half-way, a later request clears them: GuardNgin_Schedule::finish_clearing().
		update_option( GuardNgin_Clock::CLEARING, time() . '|0', true );
		self::clear( $hosts );
		$r    = GuardNgin_Fixes::do_rocket_bloat();
		$left = array_sum( self::old( $hosts ) );
		if ( self::$blind ) {
			return array( 'ok' => false, 'message' => 'The database did not answer any more, so GuardNgin does not know if WP Rocket emptied its tables.', 'later' => 1 );
		}
		update_option( self::STATE, array( 'ok' => ! $left ) + $try, false );
		if ( ! $r['ok'] || $left ) {
			return $r['ok'] ? array( 'ok' => false, 'message' => 'WP Rocket did not empty its tables. Entries with http in them: ' . $left . '. The saved pages were cleared.', 'later' => self::DAYS ) : $r;
		}
		return array( 'ok' => true, 'message' => 'WP Rocket emptied its tables. Old addresses with http in them: ' . $n . '. The saved pages are cleared. All of it fills again by itself.' );
	}
}
