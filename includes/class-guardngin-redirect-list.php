<?php
/**
 * The list of redirects: its two tables, and everything that writes into them.
 *
 * Every change says first that it begins ("rough" in the option). Until it is finished, or when PHP was killed in it, every address that is not
 * found asks the table, so no redirect is lost. A later request counts again and takes the word out.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Redirect_List
 */
class GuardNgin_Redirect_List {

	/** So many redirects in front of a page are kept in the option. With more, every page asks the table once. */
	const EARLY = 200;

	/** Option: addresses of which a person does not want a redirect that GuardNgin made by itself. Keys. */
	const REFUSED = 'guardngin_redirect_no';

	/** Option: a person wants that the list goes too when GuardNgin is deleted. */
	const LEAVE = 'guardngin_redirect_leave';

	/** What can be asked for and changed from outside. */
	const CODES = array( 301, 302 );

	/** Codes that Redirection knows too. 0 = leave this address alone. */
	const MORE = array( 0, 301, 302, 303, 307, 308, 403, 404, 410, 418, 451 );

	/**
	 * lane 155. Every other website that a person has confirmed until 1.5.4 gets the new seal, once, after the update.
	 */
	public static function seal_again() {
		global $wpdb;
		$g = 'GuardNgin_Redirects';
		if ( $g::TABLES !== $g::state()['v'] ) {
			return;
		}
		$table = $g::table();
		foreach ( (array) $wpdb->get_results( "SELECT id, old, new, okay FROM `$table` WHERE okay <> ''" ) as $row ) { // phpcs:ignore WordPress.DB -- own table.
			if ( $g::seal_before( $row ) === $row->okay ) {
				$wpdb->update( $table, array( 'okay' => $g::seal( $row ) ), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB
			}
		}
	}

	// ---------------------------------------------------------------- Tables.

	/**
	 * Make the tables, and count again when a change was not finished.
	 *
	 * @return bool Are they there?
	 */
	public static function ready() {
		global $wpdb;
		$is = GuardNgin_Redirects::state();
		if ( GuardNgin_Redirects::TABLES !== $is['v'] ) {
			$list = GuardNgin_Redirects::table();
			$miss = GuardNgin_Redirects::table( 'missed' );
			$end  = $wpdb->get_charset_collate();
			GuardNgin_Tools::make_table(
				"CREATE TABLE IF NOT EXISTS `$list` (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				k char(20) NOT NULL DEFAULT '',
				t char(20) NOT NULL DEFAULT '',
				old text NOT NULL,
				new text NOT NULL,
				kind varchar(10) NOT NULL DEFAULT 'one',
				code smallint(5) unsigned NOT NULL DEFAULT 301,
				query varchar(10) NOT NULL DEFAULT 'any',
				strict tinyint(3) unsigned NOT NULL DEFAULT 0,
				early tinyint(3) unsigned NOT NULL DEFAULT 0,
				place int(10) unsigned NOT NULL DEFAULT 0,
				active tinyint(3) unsigned NOT NULL DEFAULT 1,
				visits bigint(20) unsigned NOT NULL DEFAULT 0,
				last datetime DEFAULT NULL,
				note varchar(190) NOT NULL DEFAULT '',
				part varchar(50) NOT NULL DEFAULT '',
				made varchar(10) NOT NULL DEFAULT 'hand',
				ref bigint(20) unsigned NOT NULL DEFAULT 0,
				okay varchar(12) NOT NULL DEFAULT '',
				created datetime NOT NULL,
				tested datetime DEFAULT NULL,
				fault varchar(20) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY k (k),
				KEY t (t),
				KEY active (active,early),
				KEY tested (tested)
				) $end"
			);
			GuardNgin_Tools::make_table(
				"CREATE TABLE IF NOT EXISTS `$miss` (
				k char(20) NOT NULL,
				day date NOT NULL,
				old varchar(1000) NOT NULL DEFAULT '',
				visits int(10) unsigned NOT NULL DEFAULT 0,
				outside tinyint(3) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (k,day),
				KEY day (day)
				) $end"
			);
			foreach ( array( $list, $miss ) as $table ) {
				if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
					return false;
				}
			}
		}
		self::refresh();
		return GuardNgin_Redirects::TABLES === GuardNgin_Redirects::state()['v'];
	}

	/**
	 * Do something with the table, and keep in the option what every request has to know.
	 *
	 * @param callable $do Work.
	 * @return mixed What it gives back.
	 */
	public static function change( callable $do ) {
		self::put( array( 'rough' => time() ) );
		$out = $do();
		self::refresh();
		return $out;
	}

	/**
	 * Count again.
	 */
	public static function refresh() {
		global $wpdb;
		$table = GuardNgin_Redirects::table();
		$lock  = 'guardngin_' . substr( md5( DB_NAME . $table ), 0, 20 );
		// Two at the same time: the one that counted first must not save last.
		$mine = 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) );
		$n    = $wpdb->get_row( "SELECT COUNT(*) n, SUM(kind = 'regex') r FROM `$table` WHERE active = 1" ); // phpcs:ignore WordPress.DB
		if ( $n ) {
			$early = $wpdb->get_col( "SELECT DISTINCT k FROM `$table` WHERE active = 1 AND early > 0 LIMIT " . ( self::EARLY + 1 ) ); // phpcs:ignore WordPress.DB
			$is    = GuardNgin_Lock::fresh( GuardNgin_Redirects::OPTION );
			self::put(
				array(
					'v'     => GuardNgin_Redirects::TABLES,
					'n'     => (int) $n->n,
					'regex' => (int) $n->r > 0,
					// A pattern in front of a page: its key fits every request.
					'early' => count( $early ) > self::EARLY || in_array( 'regex', $early, true ) ? true : $early,
					'rough' => $mine ? 0 : time(),
					'seed'  => ! empty( $is['seed'] ) ? $is['seed'] : wp_generate_password( 40, false ),
					'since' => ! empty( $is['since'] ) ? $is['since'] : time(),
				)
			);
		}
		$mine && $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}

	/**
	 * Save something in the option.
	 *
	 * @param array $new Name => value.
	 */
	public static function put( $new ) { // lane 155: public for GuardNgin_Redirect_Care::new_keys().
		$is  = GuardNgin_Lock::fresh( GuardNgin_Redirects::OPTION );
		$new = $new + ( is_array( $is ) ? $is : array() );
		$new === $is || update_option( GuardNgin_Redirects::OPTION, $new, true );
	}

	// ---------------------------------------------------------------- What a person writes.

	/**
	 * Bring the words of a person, of a file or of a tool into the form of the table. Nothing is asked of the website here.
	 *
	 * @param array $in old, new, kind, code, note, active, made and so on.
	 * @return object|array Redirect, or array( code, message ) when it cannot be one.
	 */
	public static function clean( $in ) {
		$g   = 'GuardNgin_Redirects';
		$in  = array_filter( (array) $in, 'is_scalar' ) + array( 'old' => '', 'new' => '', 'kind' => 'one', 'code' => 301, 'note' => '', 'active' => 1, 'made' => 'hand', 'part' => '' );
		$old = trim( (string) $in['old'] );
		$new = trim( (string) $in['new'] );
		if ( '' === $old || '' === $new ) {
			return array( 'empty', 'Two addresses are needed: the old one and the new one.' );
		}
		if ( strlen( $old ) > $g::LONG || strlen( $new ) > $g::LONG || preg_match( '~[\x00-\x1F\x7F]~', $old . $new ) ) {
			return array( 'bad', 'This is not an address: it is too long, or it has signs in it that no address has.' );
		}
		if ( ! in_array( $in['kind'], array( 'one', 'all', 'rest' ), true ) ) {
			return array( 'kind', 'The kind must be one of these: one, all, rest.' );
		}
		if ( ! in_array( (int) $in['code'], self::CODES, true ) ) {
			return array( 'code', 'Only 301 (for good) and 302 (for some time) are possible.' );
		}
		// The old address: of this website, in its folder.
		if ( preg_match( '~^(https?:)?//~i', $old ) ) {
			if ( ! $g::is_own( preg_replace( '~^//~', 'https://', $old ) ) ) {
				return array( 'outside', 'The old address is of another website. GuardNgin can only redirect addresses of ' . $g::origin() . '.' );
			}
			$old = preg_replace( '~^(https?:)?//~i', 'https://', $old );
		} elseif ( preg_match( '~^[a-z][a-z0-9+.-]*:~i', $old ) ) {
			return array( 'bad', 'The old address must begin with / or with ' . $g::origin() . '.' );
		}
		list( $path, $query ) = $g::parts( $old );
		$base                 = $g::base();
		if ( 0 !== strpos( $path . '/', $base ) ) {
			return array( 'outside', 'This website is in ' . $base . ', so the old address must begin with that: ' . $base . ltrim( $path, '/' ) );
		}
		$in_site = '/' . ltrim( substr( $path, strlen( $base ) - 1 ), '/' );
		if ( '/' === $in_site && ( '' === $query || 'one' !== $in['kind'] ) ) {
			return array( 'front', 'The home page cannot be redirected.' );
		}
		if ( preg_match( '~^/(index\.php/?)?$~i', $in_site ) && '' === $query ) {
			return array( 'front', 'The home page cannot be redirected.' );
		}
		if ( self::is_closed( $in_site ) ) {
			return array( 'wordpress', 'WordPress needs this address itself, so it cannot be redirected.' );
		}
		if ( 'one' !== $in['kind'] && '' !== $query ) {
			return array( 'kind', 'For everything below an address, the old address must have no "?" in it.' );
		}
		$row = (object) array(
			'old'    => $g::coded( $path ) . ( '' === $query ? '' : '?' . self::ascii( $query ) ),
			'new'    => '',
			'kind'   => $in['kind'],
			'code'   => (int) $in['code'],
			'query'  => '' === $query ? 'any' : 'track',
			'strict' => 0,
			'early'  => 0,
			'place'  => 0,
			'active' => $in['active'] && 'false' !== $in['active'] ? 1 : 0,
			'note'   => self::words( $in['note'], 190 ),
			'part'   => self::words( $in['part'], 50 ),
			'made'   => substr( sanitize_key( $in['made'] ), 0, 10 ),
			'ref'    => isset( $in['ref'] ) ? (int) $in['ref'] : 0,
			'okay'   => '',
			'fault'  => '',
		);
		$new = self::address( $new );
		if ( is_array( $new ) ) {
			return $new;
		}
		$row->new = $new;
		if ( $g::is_own( $g::absolute( $new ) ) ) {
			list( $to, $q ) = $g::parts( $new );
			if ( rtrim( $to, '/' ) === rtrim( $path, '/' ) && $q === $query ) {
				return array( 'self', 'The old and the new address are the same.' );
			}
			if ( $g::small( rtrim( $to, '/' ) ) === $g::small( rtrim( $path, '/' ) ) && $q === $query ) {
				if ( 'one' !== $row->kind ) {
					return array( 'self', 'The old and the new address are the same.' );
				}
				// /About/ to /about/: WordPress shows the page for both.
				$row->strict = 1;
				$row->early  = 1;
			}
			if ( 'rest' === $row->kind && 0 === strpos( $g::small( $to ) . '/', $g::small( rtrim( $path, '/' ) ) . '/' ) ) {
				return array( 'circle', 'The new address is below the old one, so a visitor would be sent on without end.' );
			}
		}
		return $row;
	}

	/**
	 * The new address in the form of the table: a path for this website, else the complete address.
	 *
	 * @param string $new Address.
	 * @return string|array Address, or array( code, message ).
	 */
	public static function address( $new ) {
		$g   = 'GuardNgin_Redirects';
		$new = preg_match( '~^//[^/]~', $new ) ? 'https:' . $new : $new;
		if ( ! preg_match( '~^https?://~i', $new ) ) {
			if ( preg_match( '~^[a-z][a-z0-9+.-]*:~i', $new ) || preg_match( '~^[^/?#]+\.[a-z]{2,}(/|$)~i', $new ) ) {
				return array( 'bad', 'The new address must begin with / or with https://.' );
			}
			$new = '/' . ltrim( $new, '/' );
		}
		$url                         = $g::absolute( $new );
		list( $scheme, $host, $port ) = $g::host( $url );
		if ( '' === $host || ! preg_match( '~^https?://[^/?#]+([^?#]*)(?:\?([^#]*))?(?:#(.*))?$~is', $url, $p ) ) {
			return array( 'bad', 'The new address is not an address that a browser can open.' );
		}
		$tail = ( isset( $p[2] ) && '' !== $p[2] ? '?' . self::ascii( $p[2] ) : '' ) . ( isset( $p[3] ) ? '#' . self::ascii( $p[3] ) : '' );
		$path = $g::coded( $g::plain( '' === $p[1] ? '/' : $p[1] ) );
		if ( $g::is_own( $url ) ) {
			return preg_replace( '~/{2,}~', '/', $path ) . $tail;
		}
		if ( preg_match( '~[\x80-\xFF]~', $host ) ) {
			$host = function_exists( 'idn_to_ascii' ) ? (string) idn_to_ascii( $host, 0, INTL_IDNA_VARIANT_UTS46 ) : '';
			if ( '' === $host ) {
				return array( 'bad', 'The name of the other website has special letters. Write it as the browser copies it, with "xn--".' );
			}
		}
		return $scheme . '://' . $host . ( '' === $port ? '' : ':' . $port ) . $path . $tail;
	}

	/**
	 * Only simple letters, and what is written with % already stays.
	 *
	 * @param string $text Query or the part after #.
	 * @return string
	 */
	private static function ascii( $text ) {
		return preg_replace_callback(
			'~[^\x21\x23-\x3B\x3D\x3F-\x5B\x5D\x5F\x61-\x7E]~',
			static function ( $m ) {
				return rawurlencode( $m[0] );
			},
			$text
		);
	}

	/**
	 * A short text without lines and tags, not cut inside of a letter.
	 *
	 * @param string $text Text.
	 * @param int    $max  Letters.
	 * @return string
	 */
	public static function words( $text, $max ) {
		$text = trim( preg_replace( '~\s+~u', ' ', wp_strip_all_tags( (string) $text ) ) );
		return preg_match( '~^.{0,' . (int) $max . '}~u', $text, $m ) ? $m[0] : '';
	}

	/**
	 * An address that WordPress needs itself.
	 *
	 * @param string $path Path inside of the website.
	 * @return bool
	 */
	public static function is_closed( $path ) {
		return 1 === preg_match( '~^/(wp-admin|wp-includes|wp-content/(?!uploads/)|wp-login\.php|wp-cron\.php|wp-signup\.php|wp-activate\.php|wp-comments-post\.php|admin-ajax\.php|xmlrpc\.php|robots\.txt|' . preg_quote( rest_get_url_prefix(), '~' ) . ')(/|$)~i', rtrim( $path, '/' ) . '/' );
	}

	// ---------------------------------------------------------------- Read and write.

	/**
	 * One redirect.
	 *
	 * @param int $id Id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = GuardNgin_Redirects::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d AND active < 2", $id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * A part of the list.
	 *
	 * @param array $o search, only (on, off, fault, other, hand, slug, found), page, per.
	 * @return array rows, total.
	 */
	public static function find( $o = array() ) {
		global $wpdb;
		$table = GuardNgin_Redirects::table();
		$o    += array( 'search' => '', 'only' => '', 'page' => 1, 'per' => 50 );
		$where = array( 'active < 2' );
		$args  = array();
		if ( '' !== $o['search'] ) {
			$like = array();
			// As it is, and as the table has it.
			foreach ( array_unique( array( $o['search'], GuardNgin_Redirects::coded( GuardNgin_Redirects::plain( preg_replace( '~^https?://[^/]+~i', '', $o['search'] ) ) ) ) ) as $text ) {
				if ( '' !== $text ) {
					$like[] = 'old LIKE %s OR new LIKE %s OR note LIKE %s';
					$text   = '%' . $wpdb->esc_like( $text ) . '%';
					array_push( $args, $text, $text, $text );
				}
			}
			$where[] = '(' . implode( ' OR ', $like ) . ')';
		}
		$only = array(
			'on'    => 'active = 1',
			'off'   => 'active = 0',
			'fault' => "fault <> ''",
			'other' => "new LIKE 'http%%'",
			'hand'  => "made IN ('hand', 'rest', 'move')",
			'slug'  => "made = 'slug'",
			'found' => "made = 'found'",
		);
		if ( isset( $only[ $o['only'] ] ) ) {
			$where[] = $only[ $o['only'] ];
		}
		$sql   = "FROM `$table` WHERE " . implode( ' AND ', $where );
		$per   = min( 1000, max( 1, (int) $o['per'] ) );
		$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) $sql", ...$args ) : str_replace( '%%', '%', "SELECT COUNT(*) $sql" ) ); // phpcs:ignore WordPress.DB
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * $sql ORDER BY id DESC LIMIT %d OFFSET %d", ...array_merge( $args, array( $per, $per * ( max( 1, (int) $o['page'] ) - 1 ) ) ) ) ); // phpcs:ignore WordPress.DB
		return array( 'rows' => (array) $rows, 'total' => $total );
	}

	/**
	 * Is there a redirect for this old address? Not one for a folder above it.
	 *
	 * @param object $row Redirect.
	 * @param int    $not This one does not count.
	 * @return object|null
	 */
	public static function same_old( $row, $not = 0 ) {
		global $wpdb;
		$table                = GuardNgin_Redirects::table();
		list( $path, $query ) = GuardNgin_Redirects::parts( $row->old );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE k = %s AND id <> %d AND active < 2 LIMIT 200", GuardNgin_Redirects::row_key( $row ), $not ) ) as $one ) { // phpcs:ignore WordPress.DB
			if ( 'regex' !== $one->kind && ( 'one' === $one->kind ) === ( 'one' === $row->kind ) && GuardNgin_Redirects::fits( $one, $path, $query ) && GuardNgin_Redirects::fits( $row, ...GuardNgin_Redirects::parts( $one->old ) ) ) {
				return $one;
			}
		}
		return null;
	}

	/**
	 * What is made of a redirect for its row.
	 *
	 * @param object $row Redirect.
	 * @return array Column => value.
	 */
	private static function columns( $row ) {
		$out = array( 'k' => GuardNgin_Redirects::row_key( $row ), 't' => self::to_key( $row ) );
		foreach ( array( 'old', 'new', 'kind', 'code', 'query', 'strict', 'early', 'place', 'active', 'visits', 'last', 'note', 'part', 'made', 'ref', 'okay', 'tested', 'fault' ) as $name ) {
			if ( property_exists( $row, $name ) ) {
				$out[ $name ] = $row->$name;
			}
		}
		return $out;
	}

	/**
	 * Key of the new address, to find the redirects that lead to an address.
	 *
	 * @param object $row Redirect.
	 * @return string Empty for another website and for a pattern.
	 */
	private static function to_key( $row ) {
		if ( 'regex' === $row->kind || '/' !== substr( (string) $row->new, 0, 1 ) ) {
			return '';
		}
		list( $path, $query ) = GuardNgin_Redirects::parts( $row->new );
		return GuardNgin_Redirects::key( $path, GuardNgin_Redirects::query( $query ) );
	}

	/**
	 * Write a new redirect. It was tested before.
	 *
	 * @param object $row Redirect.
	 * @return int Id, 0 = the database did not take it, or somebody else made one for this address a moment ago.
	 */
	public static function insert( $row ) {
		return (int) self::change(
			static function () use ( $row ) {
				global $wpdb;
				$lock = 'guardngin_new_' . substr( md5( DB_NAME . GuardNgin_Redirects::table() ), 0, 20 );
				$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) );
				$id = 0;
				if ( ! self::same_old( $row ) && $wpdb->insert( GuardNgin_Redirects::table(), self::columns( $row ) + array( 'created' => gmdate( 'Y-m-d H:i:s' ) ) ) ) {
					$id = (int) $wpdb->insert_id;
				}
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
				$id && self::shorten( $row );
				return $id;
			}
		);
	}

	/**
	 * Change a redirect. It was tested before.
	 *
	 * @param int    $id   Id.
	 * @param object $row  Redirect.
	 * @param bool   $more Also those that lead to it, see shorten(). Never for a change by itself at night, and not for its Undo: each of them
	 *                     is tested there, and is in History.
	 * @return bool
	 */
	public static function update( $id, $row, $more = true ) {
		return (bool) self::change(
			static function () use ( $id, $row, $more ) {
				global $wpdb;
				$ok = false !== $wpdb->update( GuardNgin_Redirects::table(), self::columns( $row ), array( 'id' => $id ) );
				$ok && $more && $row->active && self::shorten( $row );
				return $ok;
			}
		);
	}

	/**
	 * Change some columns of redirects. Not for an address: that needs its key.
	 *
	 * @param array $ids Ids.
	 * @param array $new Column => value.
	 * @return int How many.
	 */
	public static function set( $ids, $new ) {
		return (int) self::change(
			static function () use ( $ids, $new ) {
				global $wpdb;
				$n = 0;
				foreach ( $ids as $id ) {
					$n += (int) $wpdb->update( GuardNgin_Redirects::table(), $new, array( 'id' => (int) $id ) );
				}
				return $n;
			}
		);
	}

	/**
	 * Delete redirects. When GuardNgin made one by itself, it does not make it again.
	 *
	 * @param array $ids Ids.
	 * @return int How many.
	 */
	public static function remove( $ids ) {
		$ids = array_filter( array_map( 'intval', (array) $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		return (int) self::change(
			static function () use ( $ids ) {
				global $wpdb;
				$table = GuardNgin_Redirects::table();
				$in    = implode( ',', $ids );
				self::refuse( (array) $wpdb->get_col( "SELECT k FROM `$table` WHERE id IN ($in) AND made IN ('found', 'slug')" ) ); // phpcs:ignore WordPress.DB -- numbers.
				return (int) $wpdb->query( "DELETE FROM `$table` WHERE id IN ($in) AND active < 2" ); // phpcs:ignore WordPress.DB -- numbers.
			}
		);
	}

	/**
	 * Remember that nobody wants a redirect for these addresses.
	 *
	 * @param array $keys Keys.
	 */
	public static function refuse( $keys ) {
		if ( $keys ) {
			update_option( self::REFUSED, array_slice( array_values( array_unique( array_merge( (array) get_option( self::REFUSED, array() ), $keys ) ) ), -500 ), false );
		}
	}

	/**
	 * Redirects that led to the old address of this one lead to its new address now. Two steps would be slower, and search engines do not
	 * like them. Only when a visitor really goes this way, for good, and to another page: the key does not know the slash at the end and capital
	 * letters, but the redirect can be exact about them, and WordPress can have a page there.
	 *
	 * @param object $row Redirect.
	 * @return int How many were changed.
	 */
	public static function shorten( $row ) {
		global $wpdb;
		$g = 'GuardNgin_Redirects';
		if ( ! $row->active || 'one' !== $row->kind || ! in_array( (int) $row->code, array( 301, 308 ), true ) || ( ! $row->early && GuardNgin_Redirect_Slugs::is_page( $row->old ) ) ) {
			return 0;
		}
		$table = $g::table();
		$n     = 0;
		list( $path, $query ) = $g::parts( $row->old );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE t = %s AND active < 2 AND kind <> 'rest' LIMIT 500", $g::key( $path, $g::query( $query ) ) ) ) as $one ) { // phpcs:ignore WordPress.DB
			$to = $row->new;
			if ( strpos( $one->new, '#' ) || ! $g::fits( $row, ...$g::parts( $one->new ) ) || GuardNgin_Redirect_Test::page( $one->new ) === GuardNgin_Redirect_Test::page( $to ) ) {
				continue;
			}
			if ( $g::fits( $one, ...$g::parts( $to ) ) && $g::is_own( $g::absolute( $to ) ) ) {
				continue; // It would go to itself.
			}
			$confirmed = $g::seal( $row ) === $row->okay;
			$one->new  = $to;
			$one->okay = $confirmed ? $g::seal( $one ) : '';
			$n        += (int) $wpdb->update( $table, array( 'new' => $one->new, 't' => self::to_key( $one ), 'okay' => $one->okay, 'tested' => null, 'fault' => '' ), array( 'id' => $one->id ) );
		}
		return $n;
	}

	// ---------------------------------------------------------------- Caches.

	/**
	 * A saved page must not stand in front of a redirect: take these addresses out of the page caches.
	 *
	 * @param array $paths Paths of this website.
	 * @param int   $much  0 = only these addresses. 1 = there was a page, so a cache that cannot forget one address forgets all. 2 = all caches
	 *                     forget all: with a page its whole branch has moved.
	 */
	public static function forget( $paths, $much = 0 ) {
		// join 160: each one by itself. An error in a cache plugin never breaks off the work of GuardNgin, and the others are still asked.
		$run = static function ( $f, ...$args ) {
			try {
				is_callable( $f ) && call_user_func_array( $f, $args );
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		};
		if ( $much ) {
			$run( 'wpfc_clear_all_cache' );
			$run( 'do_action', 'breeze_clear_all_cache' );
			$run( 'do_action', 'wphb_clear_page_cache' );
		}
		if ( 2 === $much ) {
			$run( 'rocket_clean_domain' );
			$run( 'w3tc_flush_all' );
			$run( 'wp_cache_clear_cache', is_multisite() ? get_current_blog_id() : 0 ); // With a number WP Super Cache calls get_blog_option(), which only a network has.
			$run( 'sg_cachepress_purge_cache' );
			foreach ( array( 'litespeed_purge_all', 'cache_enabler_clear_complete_cache', 'jetpack_boost_clear_page_cache_all', 'rt_nginx_helper_purge_all' ) as $hook ) {
				$run( 'do_action', $hook );
			}
			$run(
				static function () {
					is_callable( array( 'WPO_Page_Cache', 'instance' ) ) && WPO_Page_Cache::instance()->purge();
				}
			);
			return;
		}
		foreach ( array_unique( $paths ) as $path ) {
			$url = GuardNgin_Redirects::absolute( strtok( $path . '?', '?' ) );
			// WP Rocket deletes the folder of an address with everything in it. For the home page that would be the whole website.
			if ( trailingslashit( GuardNgin_Redirects::parts( $url )[0] ) === GuardNgin_Redirects::base() ) {
				$run( 'rocket_clean_home' );
			} else {
				$run( 'rocket_clean_files', array( GuardNgin_Redirects::absolute( $path ) ) );
			}
			foreach ( array_unique( array( $url, untrailingslashit( $url ), trailingslashit( $url ) ) ) as $one ) {
				foreach ( array( 'w3tc_flush_url', 'wpsc_delete_url_cache', 'sg_cachepress_purge_cache' ) as $f ) {
					$run( $f, $one );
				}
				foreach ( array( 'litespeed_purge_url', 'cache_enabler_clear_page_cache_by_url', 'jetpack_boost_clear_page_cache_url', 'rt_nginx_helper_purge_url' ) as $hook ) {
					$run( 'do_action', $hook, $one );
				}
				$run( array( 'WPO_Page_Cache', 'delete_cache_by_url' ), $one );
			}
		}
	}
}
