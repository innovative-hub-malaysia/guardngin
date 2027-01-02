<?php
/**
 * What GuardNgin does with the redirects by itself, and what it says about them.
 *
 * - Counts addresses that visitors do not find: the address, the day, and whether somebody came from another website. Nothing else.
 *   What robots and programs ask for is counted apart. Only the list on the page of the redirects shows it.
 * - Makes a redirect when something here proves that this address belongs to the website, exactly one page of this website has the same last
 *   part, and visitors asked on two different days. A visit alone proves nothing: anybody can ask for any address.
 * - Looks at the list: a chain is made short, a circle is switched off. What it cannot decide, it says.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';

/**
 * Class GuardNgin_Redirect_Care
 */
class GuardNgin_Redirect_Care {

	/** So many addresses are kept, and for so many days. */
	const MAX  = 1000;
	const DAYS = 30;

	/** A redirect that GuardNgin made by itself is for good (301) after so many days without a complaint. */
	const FIRM = 30;

	/** So many redirects are made by themselves in one night, and so many addresses are looked at. */
	const MAKE = 25;
	const SEEK = 300;

	/** So many in total. After that a person clicks. */
	const MOST = 200;

	/** Parts of a page that nobody can open alone. */
	const PARTS = array( 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'et_pb_layout', 'et_header_layout', 'et_body_layout', 'et_footer_layout', 'elementor_library' );

	/** For so many addresses of one look the own pages are searched for a link. */
	const PAGES = 30;

	/** A redirect is tested again after so many days. */
	const AGAIN = 7;

	/** So many requests to the own website in one look at the list. The rest is for the next night. */
	const TESTS = 200;

	/** So many addresses that nobody knows are opened before they are listed, in one look. */
	const LOOKS = 20;

	/** So many redirects with a problem are looked at again every hour. */
	const HOURLY = 20;

	/** So many redirects may be changed in one night, or a tenth of the list (at most of TESTS). More is no order, it is a fault somewhere. */
	const FEW = 3;

	/**
	 * lane 155. So many addresses that were never asked for come into the list in one minute, of visitors and of robots each. One scanner with
	 * the name of a browser could fill the list with words of its own. An address that is in the list counts always.
	 */
	const IN_A_MINUTE = 10;

	/** lane 155. Option: the minute, and how many came new in it, of visitors and of robots. */
	const MINUTE = 'guardngin_missed_minute';

	/** Clock for the tests, null = now. @var int|null */
	public static $now = null;

	// ---------------------------------------------------------------- Counting.

	/**
	 * Count an address that is not found.
	 *
	 * @param string $path    Path, from parts().
	 * @param bool   $outside Did the visitor come from another website?
	 * @param string $who     robot, program, or empty = a browser.
	 */
	public static function count( $path, $outside = false, $who = '' ) {
		global $wpdb;
		$table = GuardNgin_Redirects::table( 'missed' );
		// The key of an address has the letters 0 to f. With r or p before it, it is a line of its own, and no visitor is in it.
		$key = substr( substr( $who, 0, 1 ) . GuardNgin_Redirects::key( $path ), 0, 20 );
		$day = gmdate( 'Y-m-d' );
		// lane 155
		if ( $wpdb->query( $wpdb->prepare( "UPDATE `$table` SET visits = visits + 1, outside = outside | %d WHERE k = %s AND day = %s", (int) $outside, $key, $day ) ) ) { // phpcs:ignore WordPress.DB
			return;
		}
		$n = self::place_for( $key, $who ? 2 : 1 );
		if ( ! $n ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( "INSERT INTO `$table` (k, day, old, visits, outside) VALUES (%s, %s, %s, 1, %d) ON DUPLICATE KEY UPDATE visits = visits + 1, outside = outside | %d", $key, $day, substr( GuardNgin_Redirects::coded( $path ), 0, 1000 ), (int) $outside, (int) $outside ) ); // phpcs:ignore WordPress.DB
		// A robot that guesses must not fill the database. Once in a minute is enough, because so few come in.
		1 === $n && self::prune();
	}

	/**
	 * lane 155. May an address that is new today come into the list?
	 *
	 * @param string $key  Its key.
	 * @param int    $side 1 = a visitor, 2 = a robot or a program.
	 * @return int 0 = no. Else the number of this one in this minute, of both together. MAX = it is in the list from another day.
	 */
	private static function place_for( $key, $side ) {
		global $wpdb;
		$now = (int) floor( ( null === self::$now ? time() : self::$now ) / MINUTE_IN_SECONDS );
		$is  = get_option( self::MINUTE );
		$is  = is_array( $is ) && isset( $is[0], $is[1], $is[2] ) && $now === $is[0] ? $is : array( $now, 0, 0 );
		if ( $is[ $side ] >= self::IN_A_MINUTE ) {
			$table = GuardNgin_Redirects::table( 'missed' );
			return $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM `$table` WHERE k = %s LIMIT 1", $key ) ) ? self::MAX : 0; // phpcs:ignore WordPress.DB
		}
		++$is[ $side ];
		update_option( self::MINUTE, $is, false );
		return $is[1] + $is[2];
	}

	/**
	 * Old days go, and with too many addresses those that were asked for least. Of robots and programs the oldest go: they cannot push out an
	 * address that visitors asked for.
	 */
	public static function prune() {
		global $wpdb;
		$table = GuardNgin_Redirects::table( 'missed' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `$table` WHERE day < %s", self::from() ) ); // phpcs:ignore WordPress.DB
		foreach ( array( "k < 'g'" => array( self::MAX, 'SUM(visits), MAX(day)' ), "k > 'g'" => array( GuardNgin_Missing::ROWS, 'MAX(day), SUM(visits)' ) ) as $which => list( $most, $order ) ) {
			$more = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT k) FROM `$table` WHERE $which" ) - $most; // phpcs:ignore WordPress.DB
			if ( $more > 0 ) {
				self::drop( $wpdb->get_col( $wpdb->prepare( "SELECT k FROM `$table` WHERE $which GROUP BY k ORDER BY $order, k LIMIT %d", $more ) ) ); // phpcs:ignore WordPress.DB
			}
		}
	}

	/**
	 * First day that counts.
	 *
	 * @return string
	 */
	private static function from() {
		return gmdate( 'Y-m-d', time() - ( self::DAYS - 1 ) * DAY_IN_SECONDS );
	}

	/**
	 * These addresses are not in the list any more.
	 *
	 * @param array $keys Keys.
	 */
	public static function drop( $keys ) {
		global $wpdb;
		$table = GuardNgin_Redirects::table( 'missed' );
		$keys && $wpdb->query( $wpdb->prepare( "DELETE FROM `$table` WHERE k IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')', ...array_values( $keys ) ) ); // phpcs:ignore WordPress.DB
	}

	/** Did the database give no answer to lines()? @var bool */
	private static $blind = false;

	/**
	 * The addresses, most visits first. Without those that have a redirect by now, and without robots and programs.
	 *
	 * @param int $max   How many.
	 * @param int $least At least so many visits.
	 * @return array Objects: k, old, n = visits, days = different days, last, outside = somebody came from another website, and the rest as in
	 *               GuardNgin_Missing::why().
	 */
	public static function missed( $max = 100, $least = 1 ) {
		$out = array();
		foreach ( self::lines( "k < 'g'", $least, 'n DESC, days DESC', 2 * $max ) as $row ) {
			if ( count( $out ) >= $max ) {
				break;
			}
			if ( self::is_there( GuardNgin_Redirects::parts( $row->old )[0] ) ) {
				self::drop( array( $row->k ) ); // Somebody has made the page, or brought the file back.
			} elseif ( ! self::has_redirect( $row->old ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * What is worth a look, and the newest of everything that was counted: also what has a redirect, and what only robots and programs asked
	 * for. The newest first.
	 *
	 * @param int $max How many.
	 * @return array|null Objects, see missed(). One that has a redirect has say. Null = the list could not be read.
	 */
	public static function all( $max ) {
		$out         = array();
		self::$blind = false;
		$no  = (array) get_option( GuardNgin_Redirect_List::REFUSED, array() );
		$worth = array_filter(
			self::lines( "k < 'g'", GuardNgin_Missing::VISITS, 'n DESC', 2 * $max ),
			static function ( $row ) {
				return '' === GuardNgin_Missing::why( $row );
			}
		);
		foreach ( array_merge( $worth, self::lines( '1 = 1', 1, 'last DESC, n DESC', 3 * $max ) ) as $row ) {
			$key = GuardNgin_Redirects::key( GuardNgin_Redirects::parts( $row->old )[0] );
			if ( ! isset( $out[ $key ] ) ) {
				if ( count( $out ) >= $max ) {
					continue;
				}
				$out[ $key ]    = clone $row;
				$out[ $key ]->k = $key;
				$out[ $key ]->n = 0;
				if ( self::has_redirect( $row->old ) ) {
					$out[ $key ]->say = GuardNgin_Missing::DONE;
				} elseif ( in_array( $key, $no, true ) ) {
					$out[ $key ]->say = GuardNgin_Missing::REFUSED;
				}
			}
			$one  = $out[ $key ];
			$kind = array( 'r' => 'robots', 'p' => 'programs' );
			$kind = isset( $kind[ $row->k[0] ] ) ? $kind[ $row->k[0] ] : '';
			if ( $kind ) {
				$one->$kind = $row->n;
				continue;
			}
			foreach ( array( 'n', 'most', 'days', 'outside' ) as $name ) {
				$one->$name = $row->$name;
			}
		}
		if ( self::$blind ) {
			return null;
		}
		foreach ( $out as $row ) {
			if ( ! isset( $row->say ) && ! self::is_new( $row ) && '' === GuardNgin_Missing::why( $row ) ) {
				$row->say = GuardNgin_Missing::OVER;
			}
		}
		uasort(
			$out,
			static function ( $a, $b ) {
				return strcmp( $b->last, $a->last ) ? strcmp( $b->last, $a->last ) : ( $b->n !== $a->n ? $b->n - $a->n : strcmp( $a->old, $b->old ) );
			}
		);
		return array_values( $out );
	}

	/**
	 * Did somebody ask for it in the last week? Else it is over.
	 *
	 * @param object $row See missed().
	 * @return bool
	 */
	private static function is_new( $row ) {
		return $row->last >= gmdate( 'Y-m-d', time() - 7 * DAY_IN_SECONDS );
	}

	/**
	 * Lines of the table, all days of one address together.
	 *
	 * @param string $which Condition, for the key.
	 * @param int    $least At least so many visits.
	 * @param string $order Order.
	 * @param int    $max   How many.
	 * @return array Objects.
	 */
	private static function lines( $which, $least, $order, $max ) {
		global $wpdb;
		$table = GuardNgin_Redirects::table( 'missed' );
		$day   = GuardNgin_Missing::A_DAY;
		$out   = array();
		$all   = $wpdb->get_results( $wpdb->prepare( "SELECT k, MIN(old) old, SUM(visits) n, SUM(IF(visits > $day, $day, visits)) most, COUNT(*) days, MAX(day) last, MAX(outside) outside FROM `$table` WHERE day >= %s AND $which GROUP BY k HAVING n >= %d ORDER BY $order, k LIMIT %d", self::from(), $least, $max ) ); // phpcs:ignore WordPress.DB
		if ( ! is_array( $all ) || ! empty( $wpdb->last_error ) ) {
			self::$blind = true;
			return array();
		}
		foreach ( $all as $row ) {
			$out[] = (object) array( 'k' => $row->k, 'old' => $row->old, 'n' => (int) $row->n, 'most' => (int) $row->most, 'days' => (int) $row->days, 'visitors' => null, 'robots' => 0, 'programs' => 0, 'last' => $row->last, 'outside' => (bool) (int) $row->outside );
		}
		return $out;
	}

	/**
	 * Does a redirect lead on from here?
	 *
	 * @param string $old Address.
	 * @return bool
	 */
	private static function has_redirect( $old ) {
		$g                    = 'GuardNgin_Redirects';
		list( $path, $query ) = $g::parts( $old );
		return (bool) $g::pick( $g::rows( $g::keys( $path, $query, $g::state()['regex'] ) ), $path, $query );
	}

	/**
	 * Is there a page or a file at this address by now? Without a request.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function is_there( $path ) {
		$up   = wp_get_upload_dir();
		$base = GuardNgin_Redirects::plain( trailingslashit( (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ) ) );
		if ( 0 === strpos( $path, $base ) ) {
			return ! strpos( $path, '..' ) && ! strpos( $up['basedir'], '://' ) && is_file( trailingslashit( $up['basedir'] ) . substr( $path, strlen( $base ) ) );
		}
		return GuardNgin_Redirect_Slugs::is_page( GuardNgin_Redirects::coded( $path ) );
	}

	// ---------------------------------------------------------------- Where could it be now?

	/**
	 * Pages, products and categories with the same last part of the address. For a picture: the same picture under another name.
	 *
	 * @param string $old Old address.
	 * @return array sure = can GuardNgin decide this by itself, list = paths of the new addresses.
	 */
	public static function match( $old ) {
		$g    = 'GuardNgin_Redirects';
		$path = $g::parts( $old )[0];
		$file = self::picture( $path );
		if ( null !== $file ) {
			return array( 'sure' => false, 'list' => $file ? array( $file ) : array() );
		}
		// Pages 2, 3 of a list are the list. That is no sure thing.
		$bare = preg_replace( '~/(page|seite|comment-page)[/-]?\d+/?$~i', '', rtrim( $path, '/' ) );
		$part = $g::small( basename( $bare ) );
		$name = preg_replace( '~\.html?$~', '', $part );
		if ( strlen( $name ) < 3 || preg_match( '~^[\d_.-]+$~', $name ) || '/' === $bare ) {
			return array( 'sure' => false, 'list' => array() );
		}
		$was = self::once( $old );
		if ( '' !== $was['to'] && $g::key( $g::parts( $was['to'] )[0] ) !== $g::key( $path ) ) {
			return array( 'sure' => true, 'list' => array( $g::coded( $g::parts( $was['to'] )[0] ) ) );
		}
		$list = array();
		foreach ( self::named( strtolower( $g::coded( $name ) ) ) as $url ) {
			if ( $g::is_own( $url ) && ! strpos( $url, '?' ) && $g::key( $g::parts( $url )[0] ) !== $g::key( $path ) ) {
				$list[ $g::key( $g::parts( $url )[0] ) ] = $g::coded( $g::parts( $url )[0] );
			}
		}
		return array( 'sure' => 1 === count( $list ) && $name === $part && rtrim( $path, '/' ) === $bare, 'list' => array_values( $list ) );
	}

	/**
	 * Was there something at this address once? The database has to say it, because anybody can ask for any address.
	 *
	 * @param string $old Address.
	 * @return array is = yes or no, to = where the page is now, empty = it is gone.
	 */
	public static function once( $old ) {
		global $wpdb;
		$g    = 'GuardNgin_Redirects';
		$path = $g::parts( $old )[0];
		$up   = wp_get_upload_dir();
		$base = $g::plain( trailingslashit( (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ) ) );
		if ( 0 === strpos( $path, $base ) ) {
			// A file of the media library, also in one of its sizes.
			$name = substr( $path, strlen( $base ) );
			$bare = preg_replace( '~(-\d{2,4}x\d{2,4}|-scaled)(?=\.\w+$)~', '', $name );
			return array( 'is' => (bool) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM $wpdb->postmeta WHERE meta_key = '_wp_attached_file' AND meta_value IN (%s, %s, %s) LIMIT 1", $name, $bare, preg_replace( '~(?=\.\w+$)~', '-scaled', $bare ) ) ), 'to' => '' );
		}
		$slug = strtolower( $g::coded( basename( $path ) ) );
		// A page with another name now, and one in the trash. WordPress keeps the name that they had.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_status, p.post_type, p.post_password, m.meta_key FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key IN ('_wp_old_slug', '_wp_desired_post_slug') AND m.meta_value = %s LIMIT 20", $slug ) ) as $p ) {
			$trash = '_wp_desired_post_slug' === $p->meta_key;
			$post  = ( $trash ? 'trash' : 'publish' ) === $p->post_status ? get_post( (int) $p->ID ) : null;
			if ( ! $post ) {
				continue;
			}
			$then              = clone $post;
			$then->post_name   = $slug;
			$then->post_status = 'publish';
			$then->filter      = 'raw'; // So WordPress takes this one, and does not read it again.
			if ( $g::key( $g::parts( str_replace( '__trashed', '', (string) get_permalink( $then ) ) )[0] ) === $g::key( $path ) ) {
				return array( 'is' => true, 'to' => ! $trash && '' === $p->post_password && GuardNgin_Tools::is_seen( $p->post_type ) ? (string) get_permalink( (int) $p->ID ) : '' );
			}
		}
		// /project_category/leather-sofa/: a kind of page or category that no plugin and no theme knows any more. The database still has it.
		$part = explode( '/', trim( substr( $path, strlen( $g::base() ) ), '/' ) );
		if ( 2 === count( $part ) && 0 === strpos( $path, $g::base() ) ) {
			$has = array_merge(
				(array) $wpdb->get_col( $wpdb->prepare( "SELECT x.taxonomy FROM $wpdb->terms t JOIN $wpdb->term_taxonomy x ON x.term_id = t.term_id WHERE t.slug = %s LIMIT 20", $slug ) ),
				(array) $wpdb->get_col( $wpdb->prepare( "SELECT post_type FROM $wpdb->posts WHERE post_name = %s LIMIT 20", $slug ) )
			);
			foreach ( $has as $kind ) {
				if ( str_replace( '-', '_', strtolower( $part[0] ) ) === str_replace( '-', '_', $kind ) && ! taxonomy_exists( $kind ) && ! post_type_exists( $kind ) ) {
					return array( 'is' => true, 'to' => '' );
				}
			}
		}
		return array( 'is' => false, 'to' => '' );
	}

	/**
	 * Addresses of everything public with this name.
	 *
	 * @param string $slug Name as WordPress keeps it.
	 * @return array Addresses.
	 */
	public static function named( $slug ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type FROM $wpdb->posts WHERE post_name = %s AND post_status = 'publish' AND post_password = '' AND post_type <> 'attachment' LIMIT 20", $slug ) ) as $p ) {
			if ( GuardNgin_Tools::is_seen( $p->post_type ) ) {
				$out[] = get_permalink( (int) $p->ID );
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, x.taxonomy, x.count FROM $wpdb->terms t JOIN $wpdb->term_taxonomy x ON x.term_id = t.term_id WHERE t.slug = %s LIMIT 20", $slug ) ) as $t ) {
			// An empty category has a page too, but it helps nobody.
			if ( $t->count && taxonomy_exists( $t->taxonomy ) && is_taxonomy_viewable( $t->taxonomy ) ) {
				$out[] = get_term_link( (int) $t->term_id, $t->taxonomy );
			}
		}
		return array_filter( $out, 'is_string' );
	}

	/**
	 * A picture that is gone: is the same one there under another name? WordPress adds -scaled, -1 or a size to a name.
	 *
	 * @param string $path Path of the picture.
	 * @return string|null Path of the other one, empty = none, null = this is no picture in uploads.
	 */
	public static function picture( $path ) {
		$up   = wp_get_upload_dir();
		$base = GuardNgin_Redirects::plain( trailingslashit( (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ) ) );
		if ( ! preg_match( '~\.(jpe?g|png|gif|webp|avif|svg)$~i', $path ) ) {
			return null;
		}
		if ( 0 !== strpos( $path, $base ) || strpos( $path, '..' ) || strpos( $up['basedir'], '://' ) ) {
			return '';
		}
		$bare  = static function ( $name ) {
			$name = preg_replace( '~\.[a-z]+$~i', '', $name );
			do {
				$was  = $name;
				$name = preg_replace( '~(-\d{2,4}x\d{2,4}|-scaled|-rotated|-e\d{10,}|-\d)$~', '', $name );
			} while ( $was !== $name );
			return GuardNgin_Redirects::small( $name );
		};
		$in    = substr( dirname( $path ) . '/', strlen( $base ) );
		$dir   = trailingslashit( $up['basedir'] ) . $in;
		$want  = $bare( basename( $path ) );
		$best  = '';
		$worth = -1;
		foreach ( strlen( $want ) > 2 && GuardNgin_Sight::is_dir( $dir ) ? (array) GuardNgin_Sight::names( $dir ) : array() as $name ) {
			if ( $name === basename( $path ) || ! preg_match( '~\.(jpe?g|png|gif|webp|avif|svg)$~i', $name ) || $bare( $name ) !== $want ) {
				continue;
			}
			// The whole picture before a small one, and the same kind of file before another one.
			$size = preg_match( '~-(\d{2,4})x\d{2,4}\.\w+$~', $name, $m ) ? (int) $m[1] : ( strpos( $name, '-scaled.' ) ? 90000 : 80000 );
			$size = $size * 2 + ( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) === strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ? 1 : 0 );
			if ( $size > $worth ) {
				$worth = $size;
				$best  = $name;
			}
		}
		return '' === $best ? '' : GuardNgin_Redirects::coded( $base . $in . $best );
	}

	/**
	 * Page of this website with a link to this address, in its text or in a menu. Only what people of this website write: some plugins keep
	 * the messages of visitors as published posts, and a forum its topics. Words of a visitor prove nothing.
	 *
	 * @param string $old Address.
	 * @return string The page in words, empty = none was found.
	 */
	public static function linked( $old ) {
		global $wpdb;
		$path = untrailingslashit( GuardNgin_Redirects::parts( $old )[0] );
		$kind = implode( "','", array_map( 'esc_sql', array_merge( array_diff( GuardNgin_Tools::seen_types(), array( 'topic', 'reply' ) ), self::PARTS ) ) );
		foreach ( array_unique( array( $path, GuardNgin_Redirects::coded( $path ), strtolower( GuardNgin_Redirects::coded( $path ) ) ) ) as $text ) {
			$like = '%' . $wpdb->esc_like( $text ) . '%';
			$end  = '~["\'\s=(]([a-z]+:)?(//[^/"\'\s]+)?' . preg_quote( $text, '~' ) . '/?(["\'?#\s)<\\\\]|$)~i';
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_title, post_content FROM $wpdb->posts WHERE post_status = 'publish' AND post_type IN ('$kind') AND post_content LIKE %s LIMIT 5", $like ) ) as $p ) {
				if ( preg_match( $end, ' ' . $p->post_content ) ) {
					return '' === $p->post_title ? 'a page without a title' : 'the page "' . $p->post_title . '"';
				}
			}
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM $wpdb->postmeta WHERE meta_key = '_menu_item_url' AND meta_value LIKE %s LIMIT 5", $like ) ) as $url ) {
				if ( preg_match( $end, ' ' . $url ) ) {
					return 'a menu';
				}
			}
		}
		return '';
	}

	// ---------------------------------------------------------------- By itself: a redirect for an address that is not found.

	/** What this night makes, for the fix that calls make(). @var array|null */
	private static $todo = null;

	/**
	 * Addresses for which GuardNgin makes a redirect by itself: visitors asked on two different days or more, something on this website proves
	 * that the address belongs here, exactly one page has the same last part, and nobody has said no.
	 *
	 * The proof is in the database (see once()), or it is a link on an own page or in a menu. What a request says is no proof, also not the
	 * website that it names as the one before: anybody can write that. A person can still take the suggestion in the list.
	 *
	 * @return array Old address => new address.
	 */
	public static function wanted() {
		$g    = 'GuardNgin_Redirects';
		$left = self::left();
		if ( ! $left || $g::other() || ! get_option( 'permalink_structure' ) ) {
			return array();
		}
		$no  = (array) get_option( GuardNgin_Redirect_List::REFUSED, array() );
		$out = array();
		$n   = 0;
		foreach ( self::missed( self::SEEK, 2 ) as $row ) {
			if ( $row->days < 2 || in_array( $row->k, $no, true ) ) {
				continue;
			}
			$to = self::match( $row->old );
			if ( ! $to['sure'] ) {
				continue;
			}
			if ( self::once( $row->old )['is'] || ( ++$n <= self::PAGES && '' !== self::linked( $row->old ) ) ) {
				$out[ $row->old ] = $to['list'][0];
			}
		}
		return array_slice( $out, 0, min( $left, self::MAKE ), true );
	}

	/**
	 * How many redirects may still be made by themselves?
	 *
	 * @return int|null Null = the database does not say how many there are. Then none.
	 */
	private static function left() {
		global $wpdb;
		$table = GuardNgin_Redirects::table();
		$n     = $wpdb->get_var( "SELECT COUNT(*) FROM `$table` WHERE made = 'found'" ); // phpcs:ignore WordPress.DB
		return null === $n ? null : max( 0, self::MOST - (int) $n );
	}

	/**
	 * The fix "redirect-found".
	 *
	 * @return array ok, message, old, new.
	 */
	public static function make() {
		$list = array();
		foreach ( null === self::$todo ? self::wanted() : self::$todo as $old => $new ) {
			$list[] = array( 'old' => $old, 'new' => $new, 'code' => 302, 'made' => 'found', 'note' => 'Made by GuardNgin: visitors asked for the old address' );
		}
		$made = array();
		$no   = array();
		if ( $list && ! self::begin() ) {
			return array( 'ok' => false, 'message' => 'The database did not take the line for History, so no redirect was made.', 'unsure' => true );
		}
		GuardNgin_Redirect_Test::fresh();
		foreach ( GuardNgin_Redirect_Test::add( $list, array(), time() + 8 ) as $n => $r ) {
			if ( $r['ok'] && 'same' !== $r['code'] ) {
				$made[ $r['id'] ] = (object) $r;
			} elseif ( ! $r['ok'] && in_array( $r['code'], array( 'exists', 'taken', 'dead', 'circle', 'other' ), true ) ) {
				$no[] = GuardNgin_Redirects::key( GuardNgin_Redirects::parts( $list[ $n ]['old'] )[0] );
			}
		}
		// Not tried every night. A person still sees it in the list.
		GuardNgin_Redirect_List::refuse( $no );
		if ( ! $made ) {
			return array( 'ok' => false, 'message' => 'No redirect was made: the tests of the addresses were not good.' ) + ( $no ? array() : array( 'unsure' => true ) );
		}
		return self::say_made( $made );
	}

	/**
	 * Write the line in History before the first redirect. When PHP is killed, a later request finds by it what was made.
	 *
	 * @return bool Is it there? Without it nothing may be made.
	 */
	private static function begin() {
		global $wpdb;
		$table = GuardNgin_Redirects::table();
		$last  = $wpdb->get_var( "SELECT COALESCE(MAX(id), 0) FROM `$table`" ); // phpcs:ignore WordPress.DB
		return null !== $last && GuardNgin_Fixes::note( array(), array( 'after' => (int) $last ) );
	}

	/**
	 * PHP was killed while redirects were made: which ones are there? Each was tested before it was saved.
	 *
	 * @param array $old  Not used.
	 * @param array $new  after = the last id before them.
	 * @param bool  $back It broke off every time: do not ask the website any more.
	 * @return array ok, message, old, new.
	 */
	public static function finish_found( $old, $new, $back ) {
		global $wpdb;
		$table = GuardNgin_Redirects::table();
		$made  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE id > %d AND made = 'found' ORDER BY id", $new['after'] ) ) as $row ) { // phpcs:ignore WordPress.DB
			$made[ (int) $row->id ] = $row;
		}
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'The list of redirects could not be read.' ); // Once more in some minutes.
		}
		if ( ! $made ) {
			return array( 'ok' => false, 'message' => 'No redirect was made.', 'unsure' => true );
		}
		$job = (object) array( 'data' => array( 'asked' => 0, 'chain' => array(), 'circle' => array(), 'loop' => array(), 'better' => array() ) );
		$end = time() + 8;
		foreach ( $back ? array() : $made as $row ) {
			// What there is no time for, the check of the list tests.
			time() < $end && self::one( $row, $job );
		}
		return self::say_made( $made );
	}

	/**
	 * The line in History about new redirects.
	 *
	 * @param array $made Id => old, new.
	 * @return array ok, message, old, new.
	 */
	private static function say_made( $made ) {
		$text = array();
		foreach ( $made as $row ) {
			$text[] = GuardNgin_Redirect_Test::read( $row->old ) . ' to ' . GuardNgin_Redirect_Test::read( $row->new );
		}
		return array(
			'ok'      => true,
			'message' => 'Visitors asked for ' . ( 1 === count( $made ) ? 'an address that does' : count( $made ) . ' addresses that do' ) . ' not exist. ' . ( 1 === count( $made ) ? 'It leads' : 'They lead' ) . ' to the page with the same name now: ' . GuardNgin_Tools::join( $text, 5 ) . '. After ' . self::FIRM . ' days without a complaint this is for good.',
			'old'     => array(),
			'new'     => array( 'ids' => array_keys( $made ) ),
		);
	}

	// ---------------------------------------------------------------- By itself: the list stays in order.

	/**
	 * Test redirects: first those with a problem, because a problem that is over must not stay on the page, then those that were not
	 * tested for some days, some in every look.
	 *
	 * @param GuardNgin_Job $job  Place.
	 * @param bool          $only Only those with a problem.
	 * @return array|null left = how many wait, null = goes on in the next request.
	 */
	private static function test( $job, $only ) {
		global $wpdb;
		$table      = GuardNgin_Redirects::table();
		$job->data += array( 'last' => 0, 'asked' => 0, 'chain' => array(), 'circle' => array(), 'loop' => array(), 'better' => array(), 'bad' => null );
		$old        = gmdate( 'Y-m-d H:i:s', time() - self::AGAIN * DAY_IN_SECONDS );
		if ( null === $job->data['bad'] ) {
			$job->data['bad'] = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `$table` WHERE active = 1 AND fault IN ('dead', 'circle', 'unsure'" . ( $only ? '' : ", 'many'" ) . ") ORDER BY visits DESC, id LIMIT %d", $only ? self::HOURLY : self::TESTS / 2 ) ) ); // phpcs:ignore WordPress.DB
		}
		while ( $job->data['bad'] ) {
			if ( ! GuardNgin_Job::more() ) {
				return null;
			}
			$row = GuardNgin_Redirect_List::get( array_shift( $job->data['bad'] ) );
			$row && $row->active && self::one( $row, $job );
		}
		while ( ! $only && $job->data['asked'] < self::TESTS ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE id > %d AND active = 1 AND kind <> 'regex' AND code BETWEEN 300 AND 399 AND ( tested IS NULL OR tested < %s ) ORDER BY id LIMIT 20", $job->data['last'], $old ) ); // phpcs:ignore WordPress.DB
			foreach ( $rows as $row ) {
				if ( ! GuardNgin_Job::more() ) {
					return null;
				}
				$job->data['last'] = (int) $row->id;
				self::one( $row, $job );
			}
			if ( count( $rows ) < 20 ) {
				break;
			}
		}
		return array( 'left' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$table` WHERE active = 1 AND kind <> 'regex' AND code BETWEEN 300 AND 399 AND ( tested IS NULL OR tested < %s ) AND fault <> 'again'", $old ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Test one.
	 *
	 * @param object        $row Redirect.
	 * @param GuardNgin_Job $job Place.
	 */
	private static function one( $row, $job ) {
		global $wpdb;
		$g     = 'GuardNgin_Redirects';
		$own   = $g::is_own( $g::absolute( $row->new ) );
		$save  = static function ( $fault, $done = true ) use ( $row, $wpdb, $g ) {
			$wpdb->update( $g::table(), array( 'tested' => $done ? gmdate( 'Y-m-d H:i:s' ) : null, 'fault' => $fault ), array( 'id' => $row->id ) );
		};
		if ( ! $own && $g::seal( $row ) !== $row->okay ) {
			$save( 'other' );
			return;
		}
		if ( ! $own ) {
			// Another website is not opened at night. Only the own one is asked: does it send visitors there, or is a page here now?
			++$job->data['asked'];
			$is    = GuardNgin_Redirect_Test::ask( array( array( $g::absolute( $row->old ), '' ) ) )[0];
			$ok    = 'GuardNgin' === $is['by'] || ( $is['code'] >= 200 && $is['code'] < 300 ) || $g::other();
			$twice = in_array( $row->fault, array( 'again', 'unsure' ), true );
			$save( $ok ? '' : ( $twice ? 'unsure' : 'again' ), $ok || $twice );
			return;
		}
		if ( self::is_open( $row->new ) ) {
			$save( '' );
			return;
		}
		++$job->data['asked'];
		$to = GuardNgin_Redirect_Test::follow( $row, true );
		if ( 'gone' === $to['is'] || 'unsure' === $to['is'] ) {
			// Perhaps only for a moment, such as in an update. Said when the next night sees the same.
			$fault = 'gone' === $to['is'] ? 'dead' : 'unsure';
			$twice = in_array( $row->fault, array( 'again', $fault ), true );
			$save( $twice ? $fault : 'again', $twice );
			$is    = $twice && 'dead' === $fault ? self::match( $row->new ) : array( 'sure' => false );
			if ( $is['sure'] && ! strpos( $row->new, '#' ) ) {
				$job->data['better'][ $row->id ] = $is['list'][0];
			}
			return;
		}
		if ( 'circle' === $to['is'] ) {
			$save( 'circle' );
			// Only one that the visitor comes back to is switched off. The others lead to a page that goes in a circle without them.
			$job->data[ $to['self'] ? 'circle' : 'loop' ][] = (int) $row->id;
			return;
		}
		if ( $to['short'] && $g::is_own( $to['url'] ) && 'rest' !== $row->kind ) {
			$job->data['chain'][ $row->id ] = GuardNgin_Redirect_List::address( $to['url'] );
		}
		$save( '' );
	}

	/**
	 * Is this a public page, so that nobody has to open it?
	 *
	 * @param string $new Path.
	 * @return bool
	 */
	private static function is_open( $new ) {
		$g    = 'GuardNgin_Redirects';
		$id   = strpos( $new, '?' ) ? 0 : url_to_postid( $g::absolute( strtok( $new, '#' ) ) );
		$post = $id ? get_post( $id ) : null;
		return $post && 'publish' === $post->post_status && $g::parts( (string) get_permalink( $post ) )[0] === $g::parts( $new )[0];
	}

	/**
	 * The fix "redirect-tidy".
	 *
	 * @param array $do What test() has found: chain, better = id => new address, circle = ids, loop = ids behind which there is a circle. firm =
	 *                  ids that are for good now. loose = ids that were too exact, see loose().
	 * @return array ok, message, old, new.
	 */
	public static function tidy( $do ) {
		$plan = array();
		$old  = array();
		$is   = array();
		$say  = array();
		foreach ( array_merge( array_keys( $do['chain'] ), array_keys( $do['better'] ), $do['circle'], $do['firm'], $do['loose'] ) as $id ) {
			$row = GuardNgin_Redirect_List::get( $id );
			if ( $row && $row->active ) {
				$plan[ (int) $id ] = self::was( $row, in_array( $id, $do['loose'], true ) );
			}
		}
		if ( $plan && ! GuardNgin_Fixes::note( $plan, array( 'ids' => array_keys( $plan ) ) ) ) {
			return array( 'ok' => false, 'message' => 'The database did not take the line for History, so nothing in the list was changed.', 'unsure' => true );
		}
		$took = static function ( $id, $new ) use ( &$old, &$is ) {
			$row = GuardNgin_Redirect_List::get( $id );
			if ( ! $row || ! $row->active ) {
				return false;
			}
			$old[ $id ] = self::was( $row, isset( $new['strict'] ) );
			foreach ( $new as $name => $value ) {
				$row->$name = $value;
			}
			$row->fault = '';
			$is[ $id ]  = self::was( $row, isset( $new['strict'] ) );
			return GuardNgin_Redirect_List::update( $id, $row, false );
		};
		foreach ( array( 'chain' => 'lead straight to the last address now', 'better' => 'had a new address that is gone, and lead to the page with the same name now' ) as $kind => $text ) {
			$n = 0;
			foreach ( $do[ $kind ] as $id => $new ) {
				$n += (int) $took( (int) $id, array( 'new' => $new, 'okay' => '' ) );
			}
			$n && $say[] = $n . ( 1 === $n ? ' redirect: ' : ' redirects ' ) . ( 1 === $n ? 'chain' === $kind ? 'it leads straight to the last address now' : 'its new address was gone, and it leads to the page with the same name now' : $text );
		}
		$n = 0;
		foreach ( $do['circle'] as $id ) {
			// One of the circle is enough. The others are fine then.
			$row = GuardNgin_Redirect_List::get( $id );
			GuardNgin_Redirect_Test::fresh();
			if ( $row && $row->active && GuardNgin_Redirect_Test::follow( $row, true )['self'] ) {
				$n += (int) $took( (int) $id, array( 'active' => 0, 'note' => 'Switched off by GuardNgin: it went in a circle' ) );
				GuardNgin_Redirect_List::forget( array( $row->old ) );
			} elseif ( $row ) {
				GuardNgin_Redirect_List::set( array( $id ), array( 'fault' => '' ) );
			}
		}
		$n && $say[] = $n . ( 1 === $n ? ' redirect went in a circle and is off now' : ' redirects went in a circle and are off now' );
		GuardNgin_Redirect_Test::fresh();
		foreach ( $n ? $do['loop'] : array() as $id ) {
			// These led to the one that is off now.
			$row = GuardNgin_Redirect_List::get( $id );
			$row && 'circle' !== GuardNgin_Redirect_Test::follow( $row, true )['is'] && GuardNgin_Redirect_List::set( array( $id ), array( 'fault' => '' ) );
		}
		$n = 0;
		foreach ( $do['firm'] as $id ) {
			$n += (int) $took( (int) $id, array( 'code' => 301 ) );
		}
		$n && $say[] = $n . ( 1 === $n ? ' redirect that GuardNgin made ' : ' redirects that GuardNgin made ' ) . self::FIRM . ' days ago ' . ( 1 === $n ? 'is' : 'are' ) . ' for good now (301)';
		$n = 0;
		foreach ( $do['loose'] as $id ) {
			$n += (int) $took( (int) $id, array( 'strict' => 0 ) );
		}
		$n && $say[] = $n . ( 1 === $n ? ' redirect works' : ' redirects work' ) . ' without the slash at the end and with capital letters too now, because visitors asked like that';
		return $say ? array( 'ok' => true, 'message' => 'In the list of redirects: ' . implode( '. ', $say ) . '.', 'old' => $old, 'new' => array( 'ids' => array_keys( $old ), 'is' => $is ) ) : array( 'ok' => false, 'message' => 'Nothing in the list had to be changed any more.' );
	}

	/**
	 * What the fix "redirect-tidy" can change in a redirect, for Undo.
	 *
	 * @param object $row    Redirect.
	 * @param bool   $strict Also how exact it is.
	 * @return array Column => value.
	 */
	private static function was( $row, $strict = false ) {
		return array( 'new' => (string) $row->new, 'code' => (int) $row->code, 'active' => (int) $row->active, 'okay' => (string) $row->okay, 'note' => (string) $row->note ) + ( $strict ? array( 'strict' => (int) $row->strict ) : array() );
	}

	/**
	 * PHP was killed while the list was put in order: which redirects are not as before? Every single change was complete.
	 *
	 * @param array $old  Id => was().
	 * @param array $new  Not used.
	 * @param bool  $back Not used: nothing is asked of the website here.
	 * @return array ok, message, old, new.
	 */
	public static function finish_tidy( $old, $new, $back ) {
		global $wpdb;
		$is = array();
		foreach ( $old as $id => $was ) {
			$row = GuardNgin_Redirect_List::get( $id );
			if ( $wpdb->last_error ) {
				throw new RuntimeException( 'The list of redirects could not be read.' ); // Once more in some minutes.
			}
			if ( ! $row || self::was( $row, isset( $was['strict'] ) ) === $was ) {
				unset( $old[ $id ] );
			} else {
				$is[ $id ] = self::was( $row, isset( $was['strict'] ) );
			}
		}
		$n = count( $old );
		return $n ? array( 'ok' => true, 'message' => 'In the list of redirects: ' . $n . ( 1 === $n ? ' redirect was' : ' redirects were' ) . ' put in order.', 'old' => $old, 'new' => array( 'ids' => array_keys( $old ), 'is' => $is ) ) : array( 'ok' => false, 'message' => 'Nothing in the list was changed.', 'unsure' => true );
	}

	/**
	 * Redirects that GuardNgin made by itself so long ago that they are for good.
	 *
	 * @return array Ids.
	 */
	private static function firm() {
		global $wpdb;
		$table = GuardNgin_Redirects::table();
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `$table` WHERE made = 'found' AND code = 302 AND active = 1 AND fault = '' AND created < %s LIMIT 200", gmdate( 'Y-m-d H:i:s', time() - self::FIRM * DAY_IN_SECONDS ) ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Redirects that miss visitors only because of the slash at the end or of capital letters. The plugin Redirection can be so exact, and what
	 * came from there stays so, until visitors ask on two different days. The redirect itself is the proof that this address belongs here.
	 *
	 * @return array Ids.
	 */
	private static function loose() {
		global $wpdb;
		$g     = 'GuardNgin_Redirects';
		$table = $g::table();
		$no    = (array) get_option( GuardNgin_Redirect_List::REFUSED, array() );
		$out   = array();
		foreach ( $g::other() ? array() : self::missed( self::SEEK, 2 ) as $row ) {
			if ( $row->days < 2 || in_array( $row->k, $no, true ) ) {
				continue;
			}
			// The key does not know the slash and capital letters. Two redirects with the same one, or one with a query: a person wanted a difference.
			$all = $g::rows( array( $row->k ) );
			$one = 1 === count( $all ) ? GuardNgin_Redirect_List::get( $all[0]->id ) : null;
			if ( ! $one || ! $one->strict || $one->fault || GuardNgin_Redirect_Test::page( $one->old ) === GuardNgin_Redirect_Test::page( $one->new ) || $one->code < 300 || $one->code > 399 || $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `$table` WHERE active = 1 AND old LIKE %s LIMIT 1", $wpdb->esc_like( rtrim( strtok( $one->old, '?' ), '/' ) ) . '%?%' ) ) ) { // phpcs:ignore WordPress.DB
				continue;
			}
			$one->strict = 0;
			if ( $g::fits( $one, $g::parts( $row->old )[0], '' ) ) {
				$out[] = (int) $one->id;
			}
		}
		return array_slice( $out, 0, self::few( (int) $g::state()['n'] ) ); // The others in the next nights.
	}

	/**
	 * How many redirects may be changed in one night?
	 *
	 * @param int $n Redirects that are on.
	 * @return int
	 */
	private static function few( $n ) {
		return max( self::FEW, (int) ( min( $n, self::TESTS ) / 10 ) );
	}

	/** What tidy() has to do, for the fix that calls it. @var array */
	private static $do = array();

	/**
	 * Called by the fixes.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function tidy_now() {
		return self::tidy( self::$do + array( 'chain' => array(), 'better' => array(), 'circle' => array(), 'loop' => array(), 'firm' => array(), 'loose' => array() ) );
	}

	/**
	 * lane 155. A line of History from before 1.5.5 has the seal of that time.
	 *
	 * @param object $row Redirect.
	 * @param array  $was was().
	 * @return array The same with the seal of now.
	 */
	private static function with_seal( $row, $was ) {
		$is = (object) array( 'old' => $row->old, 'new' => isset( $was['new'] ) ? $was['new'] : '' );
		if ( ! empty( $was['okay'] ) && GuardNgin_Redirects::seal_before( $is ) === $was['okay'] ) {
			$was['okay'] = GuardNgin_Redirects::seal( $is );
		}
		return $was;
	}

	/**
	 * Undo of the two fixes.
	 *
	 * @param array $line Line of History.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		if ( 'redirect-found' === $line['fix'] ) {
			$n = 0;
			foreach ( $line['new']['ids'] as $id ) {
				$row = GuardNgin_Redirect_List::get( $id );
				// One that a person changed since belongs to that person.
				$n += $row && 'found' === $row->made ? GuardNgin_Redirect_List::remove( array( $id ) ) : 0;
			}
			return array( 'ok' => true, 'message' => $n ? ( 1 === $n ? 'The redirect is' : 'These ' . $n . ' redirects are' ) . ' gone. GuardNgin does not make ' . ( 1 === $n ? 'it' : 'them' ) . ' again.' : 'These redirects were gone or changed already.' );
		}
		$n    = 0;
		$stay = 0;
		foreach ( $line['old'] as $id => $was ) {
			$row = GuardNgin_Redirect_List::get( $id );
			$was = $row ? self::with_seal( $row, $was ) : $was;
			if ( $row && isset( $line['new']['is'][ $id ] ) && self::was( $row, isset( $was['strict'] ) ) !== self::with_seal( $row, $line['new']['is'][ $id ] ) ) {
				++$stay; // Somebody changed it since. Lines of 1.5.0 do not know how GuardNgin left it.
			} elseif ( $row ) {
				// Not once more by itself: this person wants it exact.
				isset( $was['strict'] ) && GuardNgin_Redirect_List::refuse( array( GuardNgin_Redirects::key( GuardNgin_Redirects::parts( $row->old )[0] ) ) );
				foreach ( $was as $name => $value ) {
					$row->$name = $value;
				}
				$n += (int) GuardNgin_Redirect_List::update( (int) $id, $row, false );
			}
		}
		return array( 'ok' => true, 'message' => $n . ( 1 === $n ? ' redirect is' : ' redirects are' ) . ' as before.' . ( $stay ? ' ' . $stay . ( 1 === $stay ? ' was changed since then, so it stays as it is.' : ' were changed since then, so they stay as they are.' ) : '' ) );
	}

	// ---------------------------------------------------------------- What the checks say.

	/**
	 * May this look repair something? The one of every hour only looks, see GuardNgin_Again.
	 *
	 * @return bool
	 */
	private static function repairs() {
		return ! GuardNgin_Site::readonly() && ! GuardNgin_Again::$now;
	}

	/**
	 * Right before look() goes on: what it has found is put right.
	 *
	 * @param GuardNgin_Job $job Place.
	 */
	public static function mend( $job ) {
		self::$do = array_intersect_key( $job->data, array( 'chain' => 1, 'better' => 1, 'circle' => 1, 'loop' => 1 ) ) + array( 'firm' => GuardNgin_Redirects::other() ? array() : self::firm() );
		foreach ( array( 'chain', 'better' ) as $kind ) {
			foreach ( self::$do[ $kind ] as $id => $new ) {
				$row = GuardNgin_Redirect_List::get( $id );
				if ( $row && $row->new === $new ) {
					unset( self::$do[ $kind ][ $id ] ); // PHP was killed right after this was done. Once is enough, also in History.
				}
			}
		}
		array_filter( array_diff_key( self::$do, array( 'loop' => 1 ) ) ) && GuardNgin_Fixes::apply( 'redirect-tidy', 'automatic' );
	}

	/**
	 * Step of the check "Content": the list itself.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null Items.
	 */
	public static function look( $job ) {
		global $wpdb;
		$t     = 'GuardNgin_Tools';
		$g     = 'GuardNgin_Redirects';
		$table = $g::table();
		if ( $g::TABLES !== $g::state()['v'] ) {
			// Only after an update that is not finished, or when the database refused the table.
			return self::ready_or_say();
		}
		$n = $wpdb->get_var( "SELECT COUNT(*) FROM `$table` WHERE active = 1" ); // phpcs:ignore WordPress.DB
		if ( null === $n ) {
			return array( $t::item( 'redirect-list', 'info', 'The list of redirects could not be read', 'The database did not answer.' ) + array( 'unknown' => 'try', 'who' => 'team' ) );
		}
		$n = (int) $n;
		if ( isset( $job->data['ends'] ) ) {
			return array_merge( self::two( $g::other() ), self::items( ...$job->data['ends'] ) ); // The upkeep has done what was found below.
		}
		if ( ! $n ) {
			return array( $t::item( 'redirect-list', 'ok', $g::other() ? 'The redirects are in the plugin Redirection' : 'No redirects', $g::other() ? 'GuardNgin can take them over: GuardNgin > Redirects.' : 'When the address of a page changes, GuardNgin makes one by itself.' ) );
		}
		$left = self::test( $job, GuardNgin_Again::$now );
		if ( null === $left ) {
			return null;
		}
		$ids = array_merge( array_keys( $job->data['chain'] + $job->data['better'] ), $job->data['circle'] );
		if ( self::repairs() && count( $ids ? $ids : $job->data['loop'] ) > self::few( $n ) ) {
			// One wrong redirect, a plugin for languages or a closed website makes them all look wrong. They wait for a person.
			GuardNgin_Redirect_List::set( array_merge( $ids, $job->data['loop'] ), array( 'fault' => 'many' ) );
		} elseif ( self::repairs() && ( $ids || ( ! $g::other() && self::firm() ) ) ) {
			$job->data['ends'] = array( $n, $left['left'] );
			return null; // See mend().
		}
		return array_merge( self::two( $g::other() ), self::items( $n, $left['left'] ) );
	}

	/**
	 * Redirects that were taken over from Redirection and are at work.
	 *
	 * @return int
	 */
	public static function taken() {
		global $wpdb;
		$table = GuardNgin_Redirects::table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table` WHERE active = 1 AND made = 'move'" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Somebody has switched Redirection on again after its list was taken over.
	 *
	 * @param bool $other Is Redirection at work?
	 * @return array Items.
	 */
	public static function two( $other ) {
		$n = $other ? self::taken() : 0;
		return $n ? array( GuardNgin_Tools::item( 'redirect-two', 'ask', 'The plugin Redirection is on again, and it answers first', 'GuardNgin has taken over its list before: ' . $n . ( 1 === $n ? ' redirect' : ' redirects' ) . '. As long as the plugin is on, a change in GuardNgin > Redirects can be without effect, and GuardNgin makes no redirects by itself.' ) + array( 'who' => 'team' ) ) : array();
	}

	/**
	 * Without the table nothing can be said.
	 *
	 * @return array
	 */
	private static function ready_or_say() {
		if ( ! GuardNgin_Site::readonly() && GuardNgin_Redirect_List::ready() ) {
			return array( GuardNgin_Tools::item( 'redirect-list', 'ok', 'No redirects', 'When the address of a page changes, GuardNgin makes one by itself.' ) );
		}
		return array( GuardNgin_Tools::item( 'redirect-list', 'info', 'The list of redirects could not be made', 'The database did not take the new table.' ) + array( 'unknown' => 'try', 'who' => 'team' ) );
	}

	/** lane 155. Redirects to another website whose yes does not fit any more, because the website got new security keys: id => mark(). */
	const KEYS = 'guardngin_redirect_keys';

	/** lane 155. So many of them stand in the point, and the button is for these. Nobody says yes to what they cannot see. */
	const LISTED = 30;

	/**
	 * lane 155. The website has new security keys. Until now every yes for another website had a seal with the old ones, so none fits, and
	 * GuardNgin sends nobody there. That must not happen in silence.
	 */
	public static function new_keys() {
		$g   = 'GuardNgin_Redirects';
		$had = '' !== $g::state()['keys'];
		if ( GuardNgin_Site::readonly() ) {
			return;
		}
		if ( $had ) {
			$again = array();
			foreach ( self::in_doubt( self::outside() ) as $row ) {
				if ( '' !== (string) $row->okay ) {
					$again[ (int) $row->id ] = self::mark( $row );
				}
			}
			// One that nobody had confirmed before is a sign of a break-in. Then nobody can tell it from the others any more: all stay a sign.
			$seen  = GuardNgin_Results::results();
			$signs = array_filter(
				isset( $seen['content'] ) ? $seen['content']['items'] : array(),
				static function ( $i ) {
					return 'redirect-other' === $i['id'];
				}
			);
			$again = $signs ? array() : $again;
			// With a seal: whoever can only write in the database cannot put a row of their own into the point with the button.
			update_option( self::KEYS, array( 'rows' => $again, 'seal' => self::seal( $again ) ), false );
		}
		// After the list: when PHP stops before this line, the next request does it once more.
		GuardNgin_Redirect_List::put( array( 'keys' => $g::keys_mark() ) );
		foreach ( $had ? self::away( self::outside() ) : array() as $i ) {
			GuardNgin_Runner::found( 'content', $i );
		}
	}

	/**
	 * Redirects to another website. Looked at in the table every time: whoever breaks in writes there.
	 *
	 * @return object[]
	 */
	private static function outside() {
		global $wpdb;
		$table = GuardNgin_Redirects::table();
		return array_filter(
			(array) $wpdb->get_results( "SELECT id, old, new, okay FROM `$table` WHERE active = 1 AND new LIKE 'http%' ORDER BY id DESC LIMIT 5000" ), // phpcs:ignore WordPress.DB
			static function ( $row ) {
				return ! GuardNgin_Redirects::is_own( $row->new );
			}
		);
	}

	/**
	 * lane 155. Those without a yes that fits.
	 *
	 * @param object[] $rows See outside().
	 * @return object[]
	 */
	private static function in_doubt( $rows ) {
		return array_values(
			array_filter(
				$rows,
				static function ( $row ) {
					return GuardNgin_Redirects::seal( $row ) !== $row->okay;
				}
			)
		);
	}

	/**
	 * lane 155. What stays the same as long as nobody changes this redirect.
	 *
	 * @param object $row Redirect.
	 * @return string
	 */
	private static function mark( $row ) {
		return substr( md5( $row->old . '|' . $row->new . '|' . $row->okay ), 0, 12 );
	}

	/**
	 * lane 155. The seal of the list in the option KEYS, made with the new security keys.
	 *
	 * @param array $rows Id => see mark().
	 * @return string
	 */
	private static function seal( $rows ) {
		return GuardNgin_Watch::seal( 'redirect keys|' . wp_json_encode( $rows ) );
	}

	/**
	 * lane 155. Those that had a yes until the website got new security keys, and that nobody changed since.
	 *
	 * @param object[] $rows See in_doubt().
	 * @return object[]
	 */
	private static function had_yes( $rows ) {
		$kept  = get_option( self::KEYS );
		$again = isset( $kept['rows'], $kept['seal'] ) && is_array( $kept['rows'] ) && is_string( $kept['seal'] ) && hash_equals( self::seal( $kept['rows'] ), $kept['seal'] ) ? $kept['rows'] : array();
		return array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $again ) {
					return isset( $again[ (int) $row->id ] ) && self::mark( $row ) === $again[ (int) $row->id ];
				}
			)
		);
	}

	/**
	 * lane 155. The points about redirects to another website.
	 *
	 * @param object[] $rows See outside().
	 * @return array Items.
	 */
	private static function away( $rows ) {
		$t     = 'GuardNgin_Tools';
		$out   = array();
		$all   = self::in_doubt( $rows );
		$again = self::had_yes( $all );
		$other = array_values( array_udiff( $all, $again, static function ( $a, $b ) {
			return $a->id - $b->id;
		} ) );
		$exact = static function ( $rows ) {
			return GuardNgin_Ignored::exact(
				array_map(
					static function ( $row ) {
						return array( $row->old, $row->new );
					},
					$rows
				)
			);
		};
		if ( $other ) {
			$out[] = $exact( $other ) + $t::item( 'redirect-other', 'ask', 'Redirects to another website that nobody confirmed: ' . count( $other ), $t::join( self::say( $other ), 5 ) . '. GuardNgin does not send visitors there.' );
		}
		if ( $again ) {
			$n     = count( $again );
			$out[] = $exact( $again ) + $t::item( 'redirect-keys', 'ask', 'Redirects to another website that have to be confirmed again: ' . $n, 'The website has new security keys. So GuardNgin does not know any more which redirects to another website a person has confirmed, and does not send visitors there until somebody says yes again. ' . implode( '. ', self::say( array_slice( $again, 0, self::LISTED ) ) ) . '. Read them first: after a break-in one of them can be from a stranger.' . ( $n > self::LISTED ? ' The button is for these ' . self::LISTED . ', then the next ones come.' : '' ), 'redirect-okay' );
		}
		return $out;
	}

	/**
	 * lane 155. The button "redirect-okay": a person says yes to all that stand in the point.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function okay() {
		$old = array();
		$is  = array();
		foreach ( array_slice( self::had_yes( self::in_doubt( self::outside() ) ), 0, self::LISTED ) as $one ) {
			$row = GuardNgin_Redirect_List::get( $one->id );
			if ( ! $row || self::mark( $row ) !== self::mark( $one ) ) {
				continue;
			}
			$old[ (int) $one->id ] = self::was( $row );

			$row->okay = GuardNgin_Redirects::seal( $row );
			GuardNgin_Redirect_List::update( (int) $one->id, $row, false );
			$is[ (int) $one->id ] = self::was( $row );
		}
		$n = count( $old );
		if ( ! $n ) {
			return array( 'ok' => false, 'message' => 'No redirect waits for this any more. Nothing was changed.' );
		}
		return array( 'ok' => true, 'message' => $n . ( 1 === $n ? ' redirect leads' : ' redirects lead' ) . ' to another website again.', 'old' => $old, 'new' => array( 'ids' => array_keys( $old ), 'is' => $is ) );
	}

	/**
	 * Redirects in words.
	 *
	 * @param object[] $rows Rows.
	 * @return string[]
	 */
	private static function say( $rows ) {
		return array_map(
			static function ( $row ) {
				return GuardNgin_Redirect_Test::read( $row->old ) . ' to ' . GuardNgin_Redirect_Test::read( $row->new );
			},
			$rows
		);
	}

	/**
	 * The points about the list.
	 *
	 * @param int $n    Redirects that are on.
	 * @param int $left Not tested yet.
	 * @return array Items.
	 */
	public static function items( $n, $left ) {
		global $wpdb;
		$t     = 'GuardNgin_Tools';
		$g     = 'GuardNgin_Redirects';
		$table = $g::table();
		$away  = self::outside();
		$out   = self::away( $away ); // lane 155
		$dead  = (array) $wpdb->get_results( "SELECT id, old, new FROM `$table` WHERE active = 1 AND fault = 'dead' ORDER BY visits DESC LIMIT 1000" ); // phpcs:ignore WordPress.DB
		if ( $dead ) {
			$out[] = $t::item( 'redirect-dead', 'ask', 'Redirects whose new address does not open: ' . count( $dead ), $t::join( self::say( $dead ), 5 ) . '.' );
		}
		$circle = (array) $wpdb->get_results( "SELECT id, old, new FROM `$table` WHERE active = 1 AND fault = 'circle' LIMIT 1000" ); // phpcs:ignore WordPress.DB
		if ( $circle ) {
			$out[] = $t::item( 'redirect-circle', 'ask', 'Redirects that go in a circle: ' . count( $circle ), $t::join( self::say( $circle ), 5 ) . '.' );
		}
		$many = (array) $wpdb->get_results( "SELECT id, old, new FROM `$table` WHERE active = 1 AND fault = 'many' ORDER BY visits DESC LIMIT 1000" ); // phpcs:ignore WordPress.DB
		if ( $many ) {
			$out[] = $t::item( 'redirect-many', 'ask', 'Redirects that GuardNgin did not change, because they were too many at once: ' . count( $many ), $t::join( self::say( $many ), 5 ) . '. Their new addresses go on to other pages or in a circle. So many at once come mostly from one wrong redirect, or from a plugin that sends every visitor to another page. GuardNgin changed none of them.' ) + array( 'who' => 'team' );
		}
		$page = (array) $wpdb->get_results( "SELECT id, old, new FROM `$table` WHERE active = 1 AND early = 1 AND kind = 'one' AND strict = 0 AND query IN ('any', 'drop') OR active = 1 AND early = 1 AND kind = 'one' AND made = 'move' LIMIT 1000" ); // phpcs:ignore WordPress.DB
		if ( $page ) {
			$out[] = $t::item( 'redirect-page', 'info', 'Pages that exist, but visitors are sent on: ' . count( $page ), $t::join( self::say( $page ), 5 ) . '. It was like that in the plugin Redirection too. To show such a page again, switch its redirect off.' );
		}
		$dark = (array) $wpdb->get_results( "SELECT id, old, new FROM `$table` WHERE active = 1 AND fault = 'unsure' LIMIT 1000" ); // phpcs:ignore WordPress.DB
		if ( $dark ) {
			$out[] = $t::item( 'redirect-dark', 'info', 'Redirects that could not be tested: ' . count( $dark ), $t::join( self::say( $dark ), 5 ) . '. This website gave no clear answer to its own server, in two nights.' ) + array( 'unknown' => 'never' );
		}
		$regex = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table` WHERE active = 1 AND kind = 'regex'" ); // phpcs:ignore WordPress.DB
		$note  = ( $left ? 'Tested so far: ' . ( $n - $left - $regex ) . '. The rest follows in the next nights. ' : '' ) . ( $regex ? 'Patterns from the plugin Redirection: ' . $regex . '. They were tested when they were taken over. ' : '' ) . ( $g::other() ? 'The plugin Redirection answers first. ' : '' );
		$well  = 'Every new address ' . ( $away ? 'on this website ' : '' ) . 'opens, and none goes in a circle.' . ( $away ? ' Redirects to other websites: ' . count( $away ) . '. GuardNgin does not open those websites, it only tests that visitors are sent there.' : '' );
		if ( ! $out || $left ) {
			array_unshift( $out, $t::item( 'redirect-list', $left ? 'info' : 'ok', 'Redirects: ' . $n, trim( $note . ( $left || $out ? '' : $well ) ) ) );
		}
		return $out;
	}

	/**
	 * Right before not_found(): redirects that were too exact, and new ones for addresses that visitors asked for.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return bool False = the time of this request is up.
	 */
	public static function found( $job ) {
		if ( ! self::repairs() || '' !== GuardNgin_Redirect_Move::here() || ( GuardNgin_Redirects::TABLES !== GuardNgin_Redirects::state()['v'] && ! GuardNgin_Redirect_List::ready() ) ) {
			return true;
		}
		$d = &$job->data;
		if ( ! isset( $d['todo'] ) ) {
			self::$do = array_filter( array( 'loose' => self::loose() ) );
			self::$do && GuardNgin_Fixes::apply( 'redirect-tidy', 'automatic' );
			self::$do  = array();
			$d['todo'] = self::wanted();
		}
		if ( $d['todo'] ) {
			if ( ! GuardNgin_Job::more( GuardNgin_Job::HARD - 12 ) ) {
				return false; // Every new one is tested. That needs time.
			}
			self::$todo = $d['todo'];
			$d['todo']  = array();
			$r          = GuardNgin_Fixes::apply( 'redirect-found', 'automatic' );
			$d['made']  = $r['ok'] ? ' ' . $r['message'] : '';
			self::$todo = null;
		}
		return true;
	}

	/**
	 * Step of the check "Content": addresses that visitors do not find, from the own list.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null Items. Null = the time of this request is up.
	 */
	public static function not_found( $job ) {
		if ( GuardNgin_Redirects::TABLES !== GuardNgin_Redirects::state()['v'] && ( GuardNgin_Site::readonly() || ! GuardNgin_Redirect_List::ready() ) ) {
			return array(); // The step after this one says it.
		}
		$t = 'GuardNgin_Tools';
		$g = 'GuardNgin_Redirects';
		$d = &$job->data;
		$d += array( 'made' => '', 'there' => array() );
		$since = (int) $g::state()['since'];
		$days  = max( 1, min( self::DAYS, (int) ceil( ( time() - $since ) / DAY_IN_SECONDS ) ) );
		$link  = array();
		$lost  = array(); // lane lost
		$may   = array();
		$rest  = array();
		$full  = 0 === self::left();
		$no    = (array) get_option( GuardNgin_Redirect_List::REFUSED, array() );
		// Only what enough visitors asked for, on enough days. Everything else is ignored, and the list on the page of the redirects says why.
		self::$blind = false;
		$all         = array_filter(
			self::missed( self::MAX, GuardNgin_Missing::VISITS ),
			static function ( $row ) {
				return '' === GuardNgin_Missing::why( $row );
			}
		);
		if ( self::$blind ) {
			return array( $t::item( 'content-404', 'info', GuardNgin_Missing::BLIND[0], GuardNgin_Missing::BLIND[1] . $d['made'] ) + array( 'unknown' => 'try' ) );
		}
		foreach ( array_slice( $all, 0, 100 ) as $n => $row ) {
			$text  = $g::plain( $row->old ) . ' (' . $row->n . ')';
			$match = self::match( $row->old );
			$page  = $n < self::PAGES ? self::linked( $row->old ) : '';
			$week  = self::is_new( $row );
			if ( ! isset( $d['there'][ $row->k ] ) && ( $match['list'] || '' !== $page || ( $week && count( $d['there'] ) < self::LOOKS ) ) ) {
				if ( ! GuardNgin_Job::more() ) {
					return null;
				}
				// Is it still so? Only WordPress itself knows every address of a category or of a plugin.
				$is                    = GuardNgin_Redirect_Test::ask( array( array( $g::absolute( $row->old ), 'none' ) ) )[0];
				$d['there'][ $row->k ] = in_array( $is['page'], array( 'yes', 'same' ), true ) || ( '' === $is['page'] && $is['code'] >= 200 && $is['code'] < 400 );
			}
			if ( ! empty( $d['there'][ $row->k ] ) ) {
				self::drop( array( $row->k ) );
				continue;
			}
			if ( ! $match['list'] && '' !== $page ) {
				$lost[ $row->old ] = $page; // lane lost
				$link[]            = 'Nothing is at ' . $g::plain( $row->old ) . ', and ' . $page . ' names it (' . $row->n . ' times, last on ' . $row->last . ')';
			} elseif ( in_array( $row->k, $no, true ) ) {
				// Somebody has said no, on the page of the redirects or with Undo, or the redirect did not pass the tests. It is still in the list there.
				continue;
			} elseif ( $week ) {
				// Nobody asked for a week: it is over. The complete list is on the page of the redirects.
				if ( ! $match['list'] ) {
					$rest[] = $text;
				} else {
					$may[] = $text;
				}
			}
		}
		$out  = array();
		$when = ( $days < self::DAYS ? 'GuardNgin counts since ' . wp_date( 'j F Y', $since ) . '.' : 'Last 30 days, without robots.' );
		if ( $link ) {
			// The same point as with the plugin Redirection, see GuardNgin_Check_Content::not_found().
			$n     = count( $link );
			$out[] = GuardNgin_Found_Image::mark( /* lane lost */ $t::item( 'content-404-page', 'ask', 'Missing on pages of this website: ' . $n, implode( '. ', array_slice( $link, 0, 6 ) ) . ( $n > 6 ? '. And ' . ( $n - 6 ) . ' more' : '' ) . '. Open the page, and put the right image or link there. GuardNgin looks at the page again every hour, and also when you open this page here. When it is right, this point goes away.' ), GuardNgin_Found_Image::files( $lost ), $n );
		}
		if ( $rest ) {
			$out[] = $t::item( 'content-404', 'ask', 'Addresses that visitors do not find: ' . count( $rest ), $t::join( $rest, 8 ) . '. Add a redirect only for a real old page, in GuardNgin > Redirects. ' . $when . $d['made'] );
		} elseif ( ! $link && ! $may ) {
			$out[] = $t::item( 'content-404', 'ok', 'No address is asked for often and not found', $when . $d['made'] );
		}
		if ( $may ) {
			$out[] = $t::item( 'redirect-suggest', 'ask', 'Addresses for which GuardNgin has a suggestion: ' . count( $may ), $t::join( $may, 5 ) . '.' . ( $full ? ' GuardNgin has made ' . self::MOST . ' redirects by itself. It does not make more, so these need a click.' : '' ) );
		}
		return $out;
	}
}
