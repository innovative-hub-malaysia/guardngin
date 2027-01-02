<?php
/**
 * Takes the redirects over from the plugin "Redirection", so that it is not needed any more.
 *
 * 1. Read its list. What GuardNgin cannot do is named, and then Redirection stays as it is.
 * 2. Copy the list. The copies wait: no visitor sees them.
 * 3. Ask every address two times from outside: as a visitor, whom Redirection answers, and with a header that only this website knows,
 *    where Redirection steps back and the copies answer. Both answers must be the same.
 * 4. Only then: the copies on, Redirection off, and some addresses once more as a visitor. Not the same: Redirection on again.
 * 5. In the next minutes up to 200 addresses are compared with the answers from before, see after(). One is wrong: Redirection on again. All
 *    are right: the plugin can go, see GuardNgin_Goes. Who starts it without a click: GuardNgin_Redirect_Auto.
 *
 * Between two steps both are on, never none of them. So PHP can be killed at any moment. The tables of Redirection are never touched.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-clock.php';
require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Redirect_Move
 */
class GuardNgin_Redirect_Move {

	/** Option: phase (test, stuck, ready), time, sum = picture of the list of Redirection, all, bad, why. */
	const STATE = 'guardngin_redirect_move';

	/** Timer. */
	const TIMER = GuardNgin_Redirects::MOVE;

	/** The other plugin. */
	const PLUGIN = 'redirection/redirection.php';

	/** Seconds for one piece of the test. */
	const PIECE = 12;

	/** So many addresses are asked once more after the change. */
	const LAST = 25;

	/** lane 156: so many addresses are compared with the answers from before, after the change. */
	const AFTER = 200;

	/** lane 156. Option: id => answer of Redirection before the change, see before(). */
	const BEFORE = 'guardngin_redirect_before';

	/** What an advertisement adds to an address, for the test. */
	const TAG = 'gclid=guardngin&utm_source=guardngin';

	/** Settings of Redirection that do something for the whole website, and what to say about each. */
	const SETS = array(
		'https'            => 'Redirection sends every visitor from http to https. Do that in WordPress or at the hosting company first, and switch it off in Redirection.',
		'preferred_domain' => 'Redirection adds or removes "www" for every visitor. Let the hosting company do that first, and switch it off in Redirection.',
		'aliases'          => 'Redirection sends visitors of other domains to this website. Let the hosting company do that first.',
		'relocate'         => 'Redirection sends the whole website to another domain.',
		'permalinks'       => 'Redirection knows an old form of all addresses ("permalink migration"). GuardNgin has nothing like that.',
		'headers'          => 'Redirection sends HTTP headers of its own with every page. GuardNgin does not do that.',
	);

	// ---------------------------------------------------------------- Read.

	/**
	 * Is Redirection at work here? Whoever deletes its folder by FTP leaves it in the list of active plugins, and WordPress does not load it.
	 *
	 * @return string Empty = not here, one = this website, all = the whole network.
	 */
	public static function here() {
		$net = is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins' ) )[ self::PLUGIN ] );
		$is  = $net ? 'all' : ( in_array( self::PLUGIN, (array) get_option( 'active_plugins', array() ), true ) ? 'one' : '' );
		if ( '' === $is || GuardNgin_Redirects::other() ) {
			return $is;
		}
		$gone = GuardNgin_Sight::aside(
			static function () {
				return GuardNgin_Sight::gone( WP_PLUGIN_DIR . '/' . self::PLUGIN );
			}
		);
		return $gone ? '' : $is;
	}

	/**
	 * Name of one of its tables.
	 *
	 * @param string $what items, groups, logs.
	 * @return string
	 */
	private static function table( $what ) {
		global $wpdb;
		return $wpdb->prefix . 'redirection_' . $what;
	}

	/**
	 * A picture of its list and of its settings. Another one = somebody changed something.
	 *
	 * @return string Empty when it cannot be read. The settings stand behind the "/", see listed().
	 */
	public static function sum() {
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT COUNT(*) n, MAX(id) m, SUM(CRC32(CONCAT_WS(\'|\', id, url, match_data, regex, position, group_id, status, action_type, action_code, action_data, match_type, title))) s FROM `' . self::table( 'items' ) . '`' ); // phpcs:ignore WordPress.DB -- own words.
		if ( ! $row ) {
			return '';
		}
		// lane 156: a setting can do something for the whole website, or change what every redirect means.
		$set = get_option( 'redirection_options' );
		$set = array_intersect_key( is_array( $set ) ? $set : array(), self::SETS + array_flip( array( 'flag_query', 'flag_case', 'flag_trailing' ) ) );
		ksort( $set );
		return $row->n . '-' . $row->m . '-' . $row->s . '/' . md5( (string) wp_json_encode( $set ) );
	}

	/**
	 * lane 156: only the list in such a picture. Versions before 1.5.15 kept nothing else.
	 *
	 * @param string $sum Picture.
	 * @return string
	 */
	private static function listed( $sum ) {
		return explode( '/', $sum )[0];
	}

	/**
	 * Read its list and say what can be taken over.
	 *
	 * @return array rows = redirects for the own table, no = what cannot be taken over (old, why), stop = reasons that are not about one redirect,
	 *               hosts = other websites, off = how many are off, never = how many do nothing because another one comes first, gone = off and
	 *               not possible, all = how many it has, null = it cannot be read.
	 */
	public static function read() {
		global $wpdb;
		$out   = array( 'rows' => array(), 'no' => array(), 'stop' => array(), 'hosts' => array(), 'off' => 0, 'never' => 0, 'gone' => 0, 'all' => null );
		$items = $wpdb->get_results( 'SELECT * FROM `' . self::table( 'items' ) . '`' ); // phpcs:ignore WordPress.DB
		$items = $wpdb->last_error ? null : $items; // An error looks like an empty list.
		$group = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM `' . self::table( 'groups' ) . '`' ) as $one ) { // phpcs:ignore WordPress.DB
			$group[ (int) $one->id ] = $one;
		}
		$set = get_option( 'redirection_options' );
		$set = is_array( $set ) ? $set : array();
		if ( ! is_array( $items ) || ( $items && ! property_exists( $items[0], 'match_data' ) ) ) {
			$out['stop'][] = 'The list of Redirection cannot be read. Update Redirection first, and open its page once.';
			return $out;
		}
		$out['all']  = count( $items );
		$out['stop'] = self::stops( $set );
		// In the order in which Redirection looks at them. Those for "not found" only come last there.
		usort(
			$items,
			static function ( $a, $b ) {
				return array( 'page' === $a->match_type, (int) $a->position, (int) $a->id ) <=> array( 'page' === $b->match_type, (int) $b->position, (int) $b->id );
			}
		);
		$free = true; // No pattern came yet that stays a pattern.
		foreach ( $items as $n => $item ) {
			$in  = isset( $group[ (int) $item->group_id ] ) ? $group[ (int) $item->group_id ] : null;
			$on  = 'enabled' === $item->status;
			$row = self::convert( $item, $set, $free );
			if ( is_object( $row ) && $on && $in && 1 !== (int) $in->module_id ) {
				$row = 'It is in a group for the file of the server (' . ( 2 === (int) $in->module_id ? 'Apache' : 'Nginx' ) . '), not in WordPress.';
			}
			if ( ! is_object( $row ) ) {
				$on ? $out['no'][] = array( self::short( $item->url ), $row ) : ++$out['gone'];
				continue;
			}
			$free         = $free && ! ( $on && 'regex' === $row->kind );
			$row->place   = $n + 1;
			$row->part    = $in ? GuardNgin_Redirect_List::words( $in->name, 50 ) : '';
			$row->active  = $on ? 2 : 3;
			$out['off']  += $on ? 0 : 1;
			$out['rows'][] = $row;
			if ( $on && $row->code >= 300 && $row->code < 400 && ! GuardNgin_Redirects::is_own( GuardNgin_Redirects::absolute( $row->new ) ) ) {
				$host                  = (string) wp_parse_url( $row->new, PHP_URL_HOST );
				$out['hosts'][ $host ] = ( isset( $out['hosts'][ $host ] ) ? $out['hosts'][ $host ] : 0 ) + 1;
			}
		}
		$out['never'] = self::never( $out['rows'] );
		return $out;
	}

	/**
	 * Settings of Redirection that do something for the whole website.
	 *
	 * @param array $set Its settings.
	 * @return array Sentences.
	 */
	private static function stops( $set ) {
		$out = array();
		foreach ( self::SETS as $name => $text ) {
			if ( ! empty( $set[ $name ] ) ) {
				$out[] = $text;
			}
		}
		if ( 'all' === self::here() ) {
			$out[] = 'Redirection is active for the whole network. Its administrator has to activate it for each website alone first.';
		}
		return $out;
	}

	/**
	 * One redirect of Redirection as a row of the own table.
	 *
	 * @param object $item Its row.
	 * @param array  $set  Its settings.
	 * @param bool   $easy May a pattern become "everything below"? Not when another pattern comes before it.
	 * @return object|string Row, or why it is not possible.
	 */
	public static function convert( $item, $set, $easy = true ) {
		$why = array(
			'login'    => 'It depends on who is logged in.',
			'role'     => 'It depends on who is logged in.',
			'agent'    => 'It depends on the browser.',
			'referrer' => 'It depends on where the visitor comes from.',
			'cookie'   => 'It depends on a cookie.',
			'header'   => 'It depends on an HTTP header.',
			'ip'       => 'It depends on the IP address.',
			'language' => 'It depends on the language of the browser.',
			'server'   => 'It is for another domain.',
			'custom'   => 'It depends on other code of this website.',
		);
		$type = '' === $item->match_type ? 'url' : $item->match_type;
		if ( ! in_array( $type, array( 'url', 'page' ), true ) ) {
			return isset( $why[ $type ] ) ? $why[ $type ] : 'It has a condition that GuardNgin does not know (' . sanitize_key( $type ) . ').';
		}
		$do = $item->action_type;
		if ( 'random' === $do ) {
			return 'It leads to a random post.';
		}
		if ( 'pass' === $do ) {
			return 'It shows another page under the old address ("pass-through").';
		}
		if ( ! in_array( $do, array( 'url', 'error', 'nothing' ), true ) ) {
			return 'GuardNgin does not know what it does (' . sanitize_key( $do ) . ').';
		}
		$code = 'nothing' === $do ? 0 : (int) $item->action_code;
		if ( ! in_array( $code, GuardNgin_Redirect_List::MORE, true ) || ( 'url' === $do && ( $code < 300 || $code > 399 ) ) || ( 'error' === $do && $code < 400 ) ) {
			return 'It answers with the code ' . $code . ', which GuardNgin does not have.';
		}
		$data = json_decode( (string) $item->match_data, true );
		$flag = ( isset( $data['source'] ) && is_array( $data['source'] ) ? $data['source'] : array() ) + $set + array( 'flag_query' => 'exact', 'flag_case' => false, 'flag_trailing' => false );
		$new  = '';
		if ( 'url' === $do ) {
			$new = (string) $item->action_data;
			if ( 'page' === $type ) {
				$data = is_serialized( $new ) ? @unserialize( trim( $new ), array( 'allowed_classes' => false ) ) : array(); // phpcs:ignore -- no objects.
				$new  = is_array( $data ) && isset( $data['url'] ) ? (string) $data['url'] : '';
			}
			if ( '' === $new ) {
				return 'It has no new address.';
			}
			if ( preg_match( '~\[(userid|userlogin|unixtime|md5|upper|lower|dashes|underscores)|%user\w+%~', $new ) ) {
				return 'It puts something into the new address that is different for every visitor.';
			}
			if ( ! preg_match( '~^(https?://[^/?#$]+([/?#]|$)|/(?!/))~i', $new ) ) {
				return 'Its new address is not complete: ' . self::short( $new );
			}
		}
		$query = array( 'exact' => 'exact', 'exactorder' => 'order', 'ignore' => 'drop', 'pass' => 'any' );
		$row   = (object) array(
			'old'    => '',
			'new'    => $new,
			'kind'   => 'one',
			'code'   => $code,
			'query'  => isset( $query[ $flag['flag_query'] ] ) ? $query[ $flag['flag_query'] ] : 'exact',
			'strict' => ( $flag['flag_case'] ? 0 : 1 ) | ( $flag['flag_trailing'] ? 0 : 2 ),
			'early'  => 'page' === $type ? 0 : 2,
			'place'  => 0,
			'visits' => (int) $item->last_count,
			'last'   => preg_match( '~^(19[89]|2)~', (string) $item->last_access ) ? $item->last_access : null,
			'note'   => GuardNgin_Redirect_List::words( (string) $item->title, 190 ),
			'made'   => 'move',
			'ref'    => (int) $item->id,
			'okay'   => '',
			'fault'  => '',
		);
		if ( $item->regex ) {
			$row->kind  = 'regex';
			$row->old   = (string) $item->url;
			$row->query = 'exact';
			if ( false === @preg_match( GuardNgin_Redirects::pattern( $row ), '/' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				return 'Its pattern has a mistake, so it does nothing: ' . self::short( $row->old );
			}
			$easy && self::easy( $row );
			if ( 'regex' === $row->kind && ! self::examples( $row ) ) {
				return 'Its pattern is too difficult to test: ' . self::short( $row->old );
			}
		} else {
			if ( preg_match( '~^https?://~i', $item->url ) && ! GuardNgin_Redirects::is_own( $item->url ) ) {
				return $why['server'];
			}
			list( $path, $q ) = GuardNgin_Redirects::parts( $item->url );
			$row->old         = GuardNgin_Redirects::coded( $path ) . ( '' === $q ? '' : '?' . $q );
		}
		if ( strlen( $row->old ) > GuardNgin_Redirects::LONG || strlen( $row->new ) > GuardNgin_Redirects::LONG ) {
			return 'Its address is too long.';
		}
		return $row;
	}

	/**
	 * Most patterns only say "everything below". Then no pattern is needed, and it costs nothing for the other pages.
	 *
	 * @param object $row Redirect with a pattern. It is changed.
	 */
	private static function easy( $row ) {
		if ( ! preg_match( '~^\^((?:/|\\\\[/.-]|[a-z0-9_-]|%[0-9a-f]{2})+?)(\(\.\*\)\$?|\.\*\$?|/\?\$|\$)?$~iD', $row->old, $m ) ) {
			return;
		}
		$path = preg_replace( '~\\\\(.)~', '$1', $m[1] );
		$end  = isset( $m[2] ) ? rtrim( $m[2], '$' ) : 'none';
		$to   = $row->new;
		$slash = '/' === substr( $path, -1 ) && strlen( $path ) > 1;
		if ( 0 === strpos( ltrim( $end ), '/?' ) ) {
			// ^/old/?$
			if ( ! preg_match( '~[$\\\\]\d~', $to ) && '/' !== $path ) {
				$row->kind   = 'one';
				$row->strict = $row->strict & 1;
			}
		} elseif ( '' === $end && isset( $m[2] ) ) {
			// ^/old$
			if ( ! preg_match( '~[$\\\\]\d~', $to ) && '/' !== $path ) {
				$row->kind   = 'one';
				$row->strict = $row->strict | 2;
			}
		} elseif ( $slash && '(.*)' === $end && preg_match( '~^[^$\\\\]*/\$1$~D', $to ) && false === strpos( $to, '?' ) ) {
			// ^/old/(.*) to /new/$1
			$row->kind = 'rest';
			$row->new  = substr( $to, 0, -2 );
		} elseif ( $slash && 'none' === $end && preg_match( '~^[^$\\\\?#]*/$~D', $to ) ) {
			// ^/old/ to /new/: only this piece is exchanged.
			$row->kind = 'rest';
		} elseif ( $slash && in_array( $end, array( '.*', '(.*)' ), true ) && ! preg_match( '~[$\\\\]\d~', $to ) ) {
			// ^/old/.* to /new/
			$row->kind = 'all';
		}
		if ( 'regex' !== $row->kind ) {
			list( $path ) = GuardNgin_Redirects::parts( $path );
			$row->old     = GuardNgin_Redirects::coded( $path );
			$row->query   = 'one' === $row->kind ? 'exact' : ( 'rest' === $row->kind ? 'any' : 'drop' );
			$row->strict  = 'one' === $row->kind ? $row->strict : $row->strict | 2;
		}
	}

	/**
	 * Does the first one take everything that the second one could take? Asked with the kinds of addresses that make a difference:
	 * with and without the slash, in capitals, with one more part in the query, and with its parts in another order.
	 *
	 * @param object $first Redirect that comes earlier.
	 * @param string $path  Path of the second one.
	 * @param string $query Its query.
	 * @param object $row   The second one.
	 * @return bool
	 */
	private static function covers( $first, $path, $query, $row ) {
		$paths = array( $path );
		if ( ! ( $row->strict & 2 ) && '/' !== $path ) {
			$paths = array( rtrim( $path, '/' ), rtrim( $path, '/' ) . '/' );
		}
		if ( ! ( $row->strict & 1 ) ) {
			foreach ( $paths as $one ) {
				$paths[] = strtoupper( $one );
				$paths[] = strtolower( $one );
			}
		}
		$queries = array( $query );
		if ( in_array( $row->query, array( 'any', 'drop' ), true ) ) {
			$queries[] = ltrim( $query . '&gn=1', '&' );
		} elseif ( 'exact' === $row->query && strpos( $query, '&' ) ) {
			$queries[] = implode( '&', array_reverse( explode( '&', $query ) ) );
		}
		foreach ( $paths as $one ) {
			foreach ( $queries as $with ) {
				if ( ! GuardNgin_Redirects::fits( $first, $one, $with ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * A redirect that never works, because another one before it takes its address: it is copied, but it is off. GuardNgin has another order
	 * than Redirection, the exact address first, and there it would begin to work.
	 *
	 * @param array $rows Redirects in the order of Redirection.
	 * @return int How many.
	 */
	private static function never( $rows ) {
		$n    = 0;
		$wide = array();
		$seen = array();
		foreach ( $rows as $row ) {
			if ( 2 !== $row->active ) {
				continue;
			}
			list( $path, $query ) = GuardNgin_Redirects::parts( $row->old );
			$key                  = GuardNgin_Redirects::key( $path );
			foreach ( 'regex' === $row->kind ? array() : array_merge( $wide, isset( $seen[ $key ] ) ? $seen[ $key ] : array() ) as $first ) {
				if ( self::covers( $first, $path, $query, $row ) ) {
					++$n;
					$row->active = 3;
					$row->note   = GuardNgin_Redirect_List::words( 'Never used: another redirect takes this address first. ' . $row->note, 190 );
					break;
				}
			}
			if ( 2 === $row->active ) {
				'one' === $row->kind ? $seen[ $key ][] = $row : $wide[] = $row;
			}
		}
		return $n;
	}

	/**
	 * Addresses with which a redirect is tested. For a pattern: addresses that visitors have really asked for, and one that is made from it.
	 *
	 * @param object $row Redirect.
	 * @return array Paths. Empty = the pattern is too difficult.
	 */
	public static function examples( $row ) {
		global $wpdb;
		if ( 'one' === $row->kind ) {
			// A space can be written in two ways, and both have to answer as before.
			list( $path, $query ) = GuardNgin_Redirects::parts( $row->old );
			$query                = '' === $query ? '' : '?' . $query;
			$more                 = strtr( $path, array( ' ' => '+', '+' => ' ' ) );
			return $more === $path ? array( $row->old ) : array( $row->old, GuardNgin_Redirects::coded( $more ) . $query );
		}
		$out = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT url FROM `' . self::table( 'logs' ) . '` WHERE redirection_id = %d ORDER BY id DESC LIMIT 20', $row->ref ) ) as $url ) { // phpcs:ignore WordPress.DB
			list( $path, $query ) = GuardNgin_Redirects::parts( $url );
			if ( GuardNgin_Redirects::fits( $row, $path, $query ) ) {
				$out[ GuardNgin_Redirects::coded( $path ) . ( '' === $query ? '' : '?' . $query ) ] = 1;
			}
		}
		$out  = array_slice( array_keys( $out ), 0, 3 );
		$made = 'regex' === $row->kind ? array( self::example( rawurldecode( $row->old ), 1 ), self::example( rawurldecode( $row->old ), 2 ) ) : array( rtrim( $row->old, '/' ) . '/', rtrim( $row->old, '/' ) . '/guardngin-test/one?a=1' );
		foreach ( $made as $url ) {
			list( $path, $query ) = GuardNgin_Redirects::parts( (string) $url );
			if ( null !== $url && GuardNgin_Redirects::fits( $row, $path, $query ) ) {
				$out[] = GuardNgin_Redirects::coded( $path ) . ( '' === $query ? '' : '?' . $query );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Make an address that fits a pattern. Only simple patterns; fits() decides afterwards if it is right.
	 *
	 * @param string $text Pattern.
	 * @param int    $n    How often something comes that can come often.
	 * @return string|null
	 */
	public static function example( $text, $n = 1 ) {
		$open = '^' !== substr( $text, 0, 1 );
		$at   = 0;
		$out  = self::piece( $text, $at, $n );
		if ( null === $out || $at < strlen( $text ) ) {
			return null;
		}
		return '/' === substr( $out, 0, 1 ) ? $out : ( $open ? '/' . $out : null );
	}

	/**
	 * A part of a pattern until its end or its bracket.
	 *
	 * @param string $text Pattern.
	 * @param int    $at   Place.
	 * @param int    $n    How often.
	 * @return string|null
	 */
	private static function piece( $text, &$at, $n ) {
		$out  = '';
		$long = strlen( $text );
		$skip = false; // Behind a "|": the first one is taken.
		while ( $at < $long ) {
			$c = $text[ $at++ ];
			if ( ')' === $c ) {
				--$at;
				return $out;
			}
			if ( '|' === $c ) {
				$skip = true;
				continue;
			}
			if ( '^' === $c || '$' === $c ) {
				continue;
			}
			if ( '(' === $c ) {
				if ( '?' === substr( $text, $at, 1 ) ) {
					if ( ':' !== substr( $text, $at + 1, 1 ) ) {
						return null;
					}
					$at += 2;
				}
				$one = self::piece( $text, $at, $n );
				if ( null === $one || ')' !== substr( $text, $at, 1 ) ) {
					return null;
				}
				++$at;
			} elseif ( '[' === $c ) {
				if ( ! preg_match( '~\G(\^?)((?:\\\\.|[^\]\\\\])+)\]~', $text, $m, 0, $at ) ) {
					return null;
				}
				$at += strlen( $m[0] );
				$one = null;
				foreach ( array( 'a', '1', 'A', '-', '_', '.', '/' ) as $try ) {
					if ( null === $one && @preg_match( '~^[' . str_replace( '~', '\\~', $m[1] . $m[2] ) . ']$~', $try ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
						$one = $try;
					}
				}
				if ( null === $one ) {
					$one = '' === $m[1] && '\\' !== $m[2][0] ? $m[2][0] : null;
				}
				if ( null === $one ) {
					return null;
				}
			} elseif ( '\\' === $c ) {
				$c     = substr( $text, $at++, 1 );
				$known = array( 'd' => '1', 'w' => 'a', 's' => ' ', 'D' => 'a', 'W' => '-', 'S' => 'a' );
				if ( isset( $known[ $c ] ) ) {
					$one = $known[ $c ];
				} elseif ( '' !== $c && ! ctype_alnum( $c ) ) {
					$one = $c;
				} else {
					return null;
				}
			} else {
				$one = '.' === $c ? 'a' : $c;
			}
			$many = 1;
			if ( preg_match( '~\G(?:([*+?])|\{(\d+)(?:,\d*)?\})[?+]?~', $text, $m, 0, $at ) ) {
				$at  += strlen( $m[0] );
				$many = '' !== $m[1] ? ( '?' === $m[1] ? $n - 1 : $n ) : (int) $m[2];
			}
			$out .= $skip ? '' : str_repeat( $one, min( 50, $many ) );
		}
		return $out;
	}

	/**
	 * A short piece for a person.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function short( $url ) {
		return GuardNgin_Redirect_List::words( GuardNgin_Redirects::plain( $url ), 90 );
	}

	// ---------------------------------------------------------------- Copy and test.

	/**
	 * Where is it?
	 *
	 * @return array phase, all, done, bad, why.
	 */
	public static function state() {
		$is = get_option( self::STATE );
		return ( is_array( $is ) ? $is : array() ) + array( 'phase' => '', 'time' => 0, 'begun' => 0, 'sum' => '', 'by' => '', 'all' => 0, 'done' => 0, 'bad' => array(), 'nbad' => 0, 'why' => '', 'proved' => 0, 'at' => 0, 'dumb' => 0, 'wrong' => '', 'rest' => '', 'undoing' => 0, 'tries' => 0, 'dead' => '', 'silent' => 0 );
	}

	/**
	 * Does somebody need the tables of Redirection now: the plugin itself, the move, or Undo?
	 *
	 * @return bool
	 */
	public static function busy() {
		return '' !== self::here() || self::waits() || in_array( self::state()['phase'], array( 'copy', 'test', 'ready' ), true );
	}

	/**
	 * Since when does GuardNgin have the redirects of Redirection?
	 *
	 * @return int Time. 0 = it has not taken them over, or somebody took that back.
	 */
	public static function since() {
		$is = self::state();
		return 'done' === $is['phase'] ? (int) $is['time'] : 0;
	}

	/**
	 * join holes: is GuardNgin replacing Redirection? Then no new version of it comes in between. It counts for a day: a test that does not come
	 * to its end must not hide a known security hole. "time" is new after every piece of the test, so the day counts from "begun", and that one
	 * stays for a week also when the takeover begins again.
	 *
	 * @return string now = addresses are being tested. done = taken over, and the plugin goes soon. Empty = no.
	 */
	public static function moves() {
		$is = self::state();
		$test = in_array( $is['phase'], array( 'copy', 'test', 'ready' ), true );
		$from = $test ? $is['begun'] : $is['time'];
		if ( $from <= time() - DAY_IN_SECONDS || $from > time() || $is['undoing'] ) {
			return '';
		}
		if ( $test || '' !== $is['wrong'] ) {
			return 'now';
		}
		if ( 'done' !== $is['phase'] || '' !== self::here() || '' !== $is['why'] . $is['dead'] ) {
			return ''; // The test found something, or an Undo did not work, so the plugin stays for now.
		}
		return $is['proved'] ? 'done' : 'now';
	}

	/**
	 * Is the test after the change not over yet? Then nobody deletes Redirection or its tables.
	 *
	 * @return bool
	 */
	public static function waits() {
		return self::since() && ! self::state()['proved'];
	}

	/**
	 * Redirection is switched off: what does the point about such plugins say?
	 *
	 * @param string $name Its name.
	 * @return array Line for the list of what can be deleted, empty = not yet. Then a sentence about it.
	 */
	public static function off( $name ) {
		$since = self::since();
		$day   = static function ( $time ) {
			return wp_date( 'j F Y', $time );
		};
		if ( ! $since ) {
			return array( $name, '' );
		}
		if ( self::waits() ) {
			return array( '', $name . ' is switched off and stays until GuardNgin has tested its addresses. GuardNgin has its redirects since ' . $day( $since ) . '.' );
		}
		return array( $name . ( self::over() ? ' (its redirects are in GuardNgin since ' . $day( $since ) . ')' : ' (somebody changed its list after GuardNgin took it over on ' . $day( $since ) . ', so look at it first)' ), '' );
	}

	/**
	 * Does GuardNgin have everything that is in the tables of Redirection? Only then the clean-up may offer to delete them. When
	 * Redirection was at work again after the move and its list is another one now, they stay.
	 *
	 * @return bool
	 */
	public static function over() {
		global $wpdb;
		$is = self::state();
		if ( 'done' !== $is['phase'] || '' !== self::here() ) {
			return false;
		}
		$there = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table( 'items' ) ) ) );
		if ( ! $there ) {
			return '' === $wpdb->last_error; // Without that table the others have only the visits of old days.
		}
		return '' !== $is['sum'] && self::listed( self::sum() ) === self::listed( $is['sum'] );
	}

	// lane 156: the old plugin goes by itself, see GuardNgin_Goes.

	/** Why it stays for some minutes. */
	const TESTS = 'GuardNgin still tests its addresses';

	/** The database did not answer. */
	const MUTE = 'the list of redirects could not be read';

	/**
	 * Why does the old plugin stay? Looked at fresh each time, never from a check of an earlier day.
	 *
	 * @return string Empty = it can go. Else why not, so that it fits behind "because".
	 */
	public static function stays() {
		global $wpdb;
		$since = self::since();
		if ( ! $since ) {
			return 'GuardNgin has not taken its redirects over';
		}
		if ( '' !== self::here() ) {
			return 'somebody switched it on again';
		}
		if ( self::state()['undoing'] ) {
			return 'somebody pressed Undo, and GuardNgin brings that to its end';
		}
		if ( '' !== self::state()['dead'] ) {
			return 'somebody pressed Undo, and it could not be switched on';
		}
		if ( self::waits() ) {
			return '' === self::state()['why'] ? self::TESTS : self::state()['why'];
		}
		if ( ! self::over() ) {
			return 'its list is another one than on ' . wp_date( 'j F Y', $since ) . ', when GuardNgin took it over, or nobody can read it';
		}
		$there = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table( 'items' ) ) ) );
		if ( ! $there ) {
			return '' === $wpdb->last_error ? '' : 'the database did not answer'; // Somebody deleted the list before.
		}
		$list = self::read();
		$own  = $wpdb->get_col( 'SELECT ref FROM `' . GuardNgin_Redirects::table() . "` WHERE made = 'move'" ); // phpcs:ignore WordPress.DB
		if ( $wpdb->last_error || null === $list['all'] ) {
			return 'the lists of redirects cannot be read';
		}
		$wide = self::wide( $list );
		if ( '' !== $wide ) {
			return $wide;
		}
		$own  = array_flip( array_map( 'intval', (array) $own ) );
		$lost = array();
		foreach ( $list['rows'] as $row ) {
			// One that is off there, or that never works because another one takes its address first, does nothing. A person may have deleted it here.
			if ( 2 === $row->active && ! isset( $own[ (int) $row->ref ] ) ) {
				$lost[] = self::short( $row->old );
			}
		}
		foreach ( $list['no'] as $no ) {
			$lost[] = $no[0];
		}
		return $lost ? 'GuardNgin does not have these of its redirects: ' . GuardNgin_Tools::join( $lost, 3 ) : '';
	}

	/**
	 * lane 156: a setting of Redirection works for the whole website.
	 *
	 * @param array $list From read().
	 * @return string To stand behind "because". Empty = none does.
	 */
	private static function wide( $list ) {
		if ( null === $list['all'] ) {
			return self::MUTE;
		}
		return ! $list['stop'] ? '' : 'a setting of it is for the whole website, and GuardNgin does not do that: ' . rtrim( explode( '. ', $list['stop'][0] )[0], '.' );
	}

	/**
	 * Does an address that came from Redirection answer as on the day of the change? All kinds first, then some from everywhere. One in
	 * each call: on a slow website each of them takes some seconds, and no request may last longer than its lock.
	 *
	 * @param int $n   Which one, from 0.
	 * @param int $max So many.
	 * @return string|null Empty = it does. Null = that was the last one. Else the address and what it answered, to stand behind "because".
	 */
	public static function answers( $n = 0, $max = self::LAST ) {
		global $wpdb;
		if ( $n >= $max ) {
			return null;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . GuardNgin_Redirects::table() . "` WHERE active = 1 AND made = 'move' ORDER BY kind = 'one', CRC32(id) LIMIT %d, 1", $n ) ); // phpcs:ignore WordPress.DB
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			return self::MUTE;
		}
		if ( ! $rows ) {
			return null;
		}
		$row = $rows[0];
		// After the clean-up the visits of Redirection are not there any more, and that is no error.
		$loud = $wpdb->suppress_errors( true );
		$urls = self::examples( $row );
		$wpdb->suppress_errors( $loud );
		if ( ! $urls ) {
			return '';
		}
		// A pattern has more than one address, and some are from the lists of visits. Take the one that was asked before the change.
		$url = reset( $urls );
		$was = null;
		foreach ( $urls as $one ) {
			$was = self::before( $row, $one );
			if ( $was ) {
				$url = $one;
				break;
			}
		}
		$url                = GuardNgin_Redirects::absolute( $url );
		$is                 = GuardNgin_Redirect_Test::ask( array( array( $url, 'only', true ), array( $url, '', true ) ) );
		list( $want, $got ) = self::settle( $url, $is[0], $is[1] );
		if ( ! self::equal( $want, $got ) ) {
			$say = self::text( $want );
		} elseif ( $was ) {
			// The answer from before decides, also when that was a page: a redirect that is only for "not found" lets it open.
			// Who sends the visitor on? GuardNgin, or the same one as before. WordPress also guesses addresses, and that is no redirect of this list.
			$by = in_array( strtolower( $got['by'] ), array( '', 'guardngin', 'redirection' === $was['by'] ? '' : $was['by'] ), true );
			if ( $by && $was['code'] === $got['code'] && self::target( $was['to'] ) === self::target( $got['to'] ) ) {
				return '';
			}
			$say = self::text( $was ) . ( $by ? '' : ' from GuardNgin' );
		} elseif ( self::works( $row, $got ) ) {
			return '';
		} else {
			$say = $row->code . ( 'one' === $row->kind && $row->code < 400 ? ' to ' . GuardNgin_Redirect_Test::read( $row->new ) : '' );
		}
		return self::differs( GuardNgin_Redirect_Test::read( $url ), $say, self::text( $got ), 'answers' );
	}

	/**
	 * What did Redirection answer for this address before the change?
	 *
	 * @param object $row Redirect of GuardNgin.
	 * @param string $url Address, from examples().
	 * @return array|null code, to. Null = not known, or somebody changed this redirect since.
	 */
	private static function before( $row, $url ) {
		$all = get_option( self::BEFORE );
		$was = isset( $all[ $row->id ]['code'] ) ? $all[ $row->id ] : null;
		return $was && self::mark( $row, $url ) === $was['mark'] ? $was : null;
	}

	/**
	 * Is it still the same redirect, and the same address? The address itself is not kept: a visitor can have asked for it.
	 *
	 * @param object $row Redirect.
	 * @param string $url Address.
	 * @return string
	 */
	private static function mark( $row, $url ) {
		return md5( $row->old . "\n" . $row->new . "\n" . $row->kind . "\n" . $row->code . "\n" . $url );
	}

	/**
	 * Redirection is off: ask the website in small pieces. Up to 200 addresses, and each one has to answer as before. The caller has the lock.
	 *
	 * @return bool Is a pause needed before the next piece? True when the server or the database gave no good answer.
	 */
	private static function after() {
		$is    = self::state();
		$until = time() + self::PIECE;
		if ( '' === $is['wrong'] && '' !== self::here() ) {
			wp_clear_scheduled_hook( self::TIMER ); // Somebody switched it on again. That has a point of its own.
			return false;
		}
		if ( '' === $is['wrong'] ) {
			$first = $is['at'];
			do {
				GuardNgin_Pace::rest();
				$bad = self::answers( $is['at'], self::AFTER );
				if ( self::MUTE === $bad ) {
					return true; // The database, not the redirects. Again in some minutes.
				}
				if ( null === $bad ) {
					wp_clear_scheduled_hook( self::TIMER );
					self::keep( array( 'time' => $is['time'], 'proved' => time(), 'why' => '', 'silent' => 0 ) );
					GuardNgin_Schedule::early( 2 ); // The plugin goes with the next check, and that one comes now.
					return false;
				}
				if ( '' !== $bad ) {
					break;
				}
				++$is['at'];
				self::keep( array( 'time' => $is['time'], 'at' => $is['at'], 'dumb' => 0, 'why' => '' ) );
			} while ( time() < $until && GuardNgin_Job::more() );
			if ( '' === $bad ) {
				return false;
			}
			if ( preg_match( '~ answers 5\d\d\b| gave no answer in time$~', $bad ) ) {
				if ( $first !== $is['at'] ) {
					return false; // It had only what was left of the time. The next piece begins with it.
				}
				if ( $is['dumb'] < 2 ) {
					// A busy server is no wrong redirect. The same address again in some minutes, and only the third time counts.
					self::keep( array( 'time' => $is['time'], 'dumb' => $is['dumb'] + 1 ) );
					return true;
				}
			}
			if ( ! is_array( get_option( self::BEFORE ) ) || ! GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/' . self::PLUGIN ) ) {
				// Taken over before 1.5.13. Nobody knows what it answered then, and its list can be an old one now. So nothing is switched.
				wp_clear_scheduled_hook( self::TIMER );
				self::keep( array( 'time' => $is['time'], 'why' => $bad, 'rest' => time() . '/' . self::mine(), 'silent' => self::silent( array( 'bad' => array(), 'why' => $bad ) ) ) );
				return false;
			}
			// Written down first: when PHP is stopped in the middle, the next piece goes on with it.
			$is['wrong'] = 'After the change ' . $bad . '.';
			self::keep( array( 'time' => $is['time'], 'wrong' => $is['wrong'] ) );
		}
		$r = GuardNgin_Events::own(
			static function () use ( $is ) {
				return self::back( $is['wrong'] );
			},
			'fix redirect-move'
		);
		wp_clear_scheduled_hook( self::TIMER );
		if ( '' === self::here() ) {
			self::keep( array( 'time' => $is['time'], 'wrong' => '', 'why' => rtrim( GuardNgin_Goes::bare( $r['message'] ), '.' ), 'rest' => time() . '/' . self::mine(), 'silent' => self::silent( array( 'bad' => array(), 'why' => $is['wrong'] ) ) ) );
			return false;
		}
		foreach ( array_reverse( GuardNgin_Fix_Log::log() ) as $line ) {
			if ( 'redirect-move' === $line['fix'] && $line['ok'] && ! $line['undone'] ) {
				GuardNgin_Fixes::taken_back( $line['key'] );
				break;
			}
		}
		GuardNgin_Events::add( 'guard', 'redirect-back', 'info', 'The plugin Redirection is on again', array( 'what' => $r['message'] ) );
		self::keep( array( 'wrong' => '' ) );
		return false;
	}

	/**
	 * Is there something to do after the change: addresses to ask, or a way back that broke off?
	 *
	 * @return bool
	 */
	private static function is_after() {
		return self::waits() || '' !== self::state()['wrong'];
	}

	/** An address answered in another way when the plugin was about to go. So nothing is proved any more. */
	public static function doubt() {
		self::keep( array( 'time' => self::since(), 'proved' => 0, 'at' => 0, 'dumb' => 0 ) );
		self::plan();
	}

	/**
	 * A picture of the redirects that came from Redirection, as GuardNgin has them now.
	 *
	 * @return string
	 */
	private static function mine() {
		global $wpdb;
		return md5( (string) wp_json_encode( $wpdb->get_results( 'SELECT id, old, new, kind, code, active FROM `' . GuardNgin_Redirects::table() . "` WHERE made = 'move' ORDER BY id" ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * The test after the change goes on. When it found something, it begins again after a week, or when somebody changed one of these redirects:
	 * up to 200 questions in every check would be too much for a website.
	 */
	public static function again() {
		$is   = self::state();
		$rest = explode( '/', $is['rest'] . '/' );
		if ( '' !== $is['why'] && ! self::soon( $is ) && (int) $rest[0] > time() - GuardNgin_Redirect_Auto::REST && self::mine() === $rest[1] ) {
			return;
		}
		'' === $is['why'] || self::keep( array( 'time' => self::since(), 'at' => 0, 'dumb' => 0 ) );
		self::plan();
	}

	/**
	 * Keep something about it.
	 *
	 * @param array $new New values.
	 */
	private static function keep( $new ) {
		update_option( self::STATE, $new + array( 'time' => time() ) + self::state(), false );
	}

	/**
	 * lane 156: a new beginning, without anything from before. One write: the old note is never deleted first. PHP can be stopped between two
	 * writes, and without any note the next check would take Redirection over again, also when a person had just pressed Undo or Stop.
	 *
	 * @param array $new Values.
	 */
	private static function fresh( $new ) {
		update_option( self::STATE, $new + array( 'time' => time(), 'begun' => self::state()['begun'] /* join holes: see moves() */ ), false );
	}

	/**
	 * Begin: copy the list. The caller has the lock.
	 *
	 * @param array  $hosts Other websites that the person has confirmed.
	 * @param string $by    lane 156: who starts it. Empty = the person who is here.
	 * @return array ok, message.
	 */
	public static function start( $hosts, $by = '' ) {
		global $wpdb;
		if ( 'one' !== self::here() || ! GuardNgin_Redirect_List::ready() ) {
			return array( 'ok' => false, 'message' => 'Redirection is not active on this website.' );
		}
		$sum  = self::sum();
		$list = self::read();
		if ( $list['stop'] || $list['no'] ) {
			return array( 'ok' => false, 'message' => 'Not everything can be taken over, so Redirection stays.' );
		}
		if ( ! $list['all'] && ( 'automatic' !== $by || null === $list['all'] ) ) { // lane 156: by itself an empty list is no reason to keep the plugin.
			return array( 'ok' => false, 'message' => 'Redirection has no redirects, so there is nothing to take over. Switch it off under Plugins.' );
		}
		if ( array_diff( array_keys( $list['hosts'] ), $hosts ) ) {
			return array( 'ok' => false, 'message' => 'Some redirects lead to other websites. Look at their names first.' );
		}
		$twin = self::twins( $list['rows'] );
		if ( $twin ) {
			return array( 'ok' => false, 'message' => 'These addresses have a redirect in GuardNgin already. Delete it there first: ' . GuardNgin_Tools::join( $twin, 5 ) . '.' );
		}
		$was   = self::state();
		$begun = $was['begun']; // join holes: see moves().
		self::clear();
		self::for_good();
		self::fresh( array( 'phase' => 'copy', 'begun' => $begun > time() - WEEK_IN_SECONDS && $begun <= time() ? $begun : time(), 'sum' => $sum, 'by' => '' !== $by ? $by : ( is_user_logged_in() ? wp_get_current_user()->user_login : 'command line' ), 'proved' => 0, 'at' => 0, 'wrong' => '', 'all' => 0, 'done' => 0, 'bad' => array(), 'nbad' => 0, 'why' => '', 'silent' => $was['sum'] === $sum ? $was['silent'] : 0 ) );
		$n = 0;
		foreach ( array_chunk( $list['rows'], 200 ) as $part ) {
			$n += self::copy( $part );
		}
		if ( count( $list['rows'] ) !== $n ) {
			// A person's Undo or Stop from before stays. Else the timer tries it again after a rest, and not in every check.
			$why = 'The database did not take all redirects. Nothing was changed.';
			self::clear();
			self::fresh( in_array( $was['phase'], array( 'undone', 'stopped' ), true ) ? $was : array( 'phase' => 'stuck', 'sum' => $sum, 'why' => $why ) );
			return array( 'ok' => false, 'message' => $why );
		}
		self::keep( array( 'phase' => 'test', 'all' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . GuardNgin_Redirects::table() . '` WHERE active = 2' ) ) ); // phpcs:ignore WordPress.DB
		// lane 156: what Redirection answers for these is kept in the test. All kinds first, then some from everywhere, as in answers().
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM `' . GuardNgin_Redirects::table() . "` WHERE active = 2 ORDER BY kind = 'one', CRC32(id) LIMIT %d", self::AFTER ) ); // phpcs:ignore WordPress.DB
		update_option( self::BEFORE, array_fill_keys( array_map( 'intval', $ids ), array() ), false );
		self::plan();
		return array( 'ok' => true, 'message' => ( 1 === $n ? '1 redirect is' : $n . ' redirects are' ) . ' copied. Now every address is tested.' );
	}

	/**
	 * Addresses that are in the own list too, with another end.
	 *
	 * @param array $rows Redirects.
	 * @return array Addresses.
	 */
	private static function twins( $rows ) {
		$out = array();
		if ( GuardNgin_Redirects::state()['n'] ) {
			foreach ( $rows as $row ) {
				$twin = 'regex' === $row->kind || 2 !== $row->active ? null : GuardNgin_Redirect_List::same_old( $row );
				if ( $twin && $twin->active ) {
					$out[] = GuardNgin_Redirect_Test::read( $twin->old );
				}
			}
		}
		return $out;
	}

	/**
	 * Write some rows at once.
	 *
	 * @param array $rows Redirects.
	 * @return int How many.
	 */
	private static function copy( $rows ) {
		global $wpdb;
		$g    = 'GuardNgin_Redirects';
		$args = array();
		foreach ( $rows as $row ) {
			$row->okay = $row->code >= 300 && $row->code < 400 && ! $g::is_own( $g::absolute( $row->new ) ) ? $g::seal( $row ) : '';
			$own       = 'regex' !== $row->kind && '/' === substr( $row->new, 0, 1 );
			$to        = $g::parts( $row->new );
			array_push( $args, $g::row_key( $row ), $own ? $g::key( $to[0], $g::query( $to[1] ) ) : '', $row->old, $row->new, $row->kind, $row->code, $row->query, $row->strict, $row->early, $row->place, $row->active, $row->visits, $row->last ? $row->last : '1970-01-01 00:00:00', $row->note, $row->part, 'move', $row->ref, $row->okay, gmdate( 'Y-m-d H:i:s' ) );
		}
		$one = '(%s, %s, %s, %s, %s, %d, %s, %d, %d, %d, %d, %d, %s, %s, %s, %s, %d, %s, %s)';
		$n   = $wpdb->query( $wpdb->prepare( 'INSERT INTO `' . $g::table() . '` (k, t, old, new, kind, code, query, strict, early, place, active, visits, last, note, part, made, ref, okay, created) VALUES ' . implode( ',', array_fill( 0, count( $rows ), $one ) ), ...$args ) ); // phpcs:ignore WordPress.DB
		return (int) $n;
	}

	/** Take the copies away. Redirection was never touched. The note about it stays: write the new one over it, see fresh(). */
	private static function clear() {
		global $wpdb;
		if ( GuardNgin_Redirects::TABLES === GuardNgin_Redirects::state()['v'] ) {
			$wpdb->query( 'DELETE FROM `' . GuardNgin_Redirects::table() . '` WHERE active > 1' ); // phpcs:ignore WordPress.DB
		}
		wp_clear_scheduled_hook( self::TIMER );
		delete_option( self::BEFORE );
	}

	/** The redirects of an earlier take-over belong to the website for good. Else turn() would switch them off with the new ones when this one breaks off. Only the note of who made them changes. */
	private static function for_good() {
		$GLOBALS['wpdb']->query( 'UPDATE `' . GuardNgin_Redirects::table() . "` SET made = 'hand' WHERE made = 'move' AND active < 2" ); // phpcs:ignore WordPress.DB
	}

	/** lane 156: somebody switched Redirection on, so it does start. */
	public static function starts() {
		'' === self::state()['dead'] || self::keep( array( 'time' => self::state()['time'], 'dead' => '' ) );
	}

	/** lane 156: a person stopped the test. GuardNgin does not begin again by itself. */
	public static function stop() {
		self::fresh( array( 'phase' => 'stopped' ) );
		self::clear();
	}

	/** The next piece in some minutes, when nobody looks at the page. */
	public static function plan() {
		wp_next_scheduled( self::TIMER ) || wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::TIMER );
	}

	/** The timer. One website of a server at a time, and in the same short pieces as the checks. */
	public static function on() {
		guardngin_load_checks();
		if ( ( ! in_array( self::state()['phase'], array( 'test', 'ready', 'stopped' ), true ) && ! self::is_after() ) || ! GuardNgin_Schedule::may( self::TIMER ) ) {
			return;
		}
		// First the timer, then the work: PHP can be killed in it.
		self::plan();
		GuardNgin_Schedule::follow(); // lane 156: the next piece comes after a breath, also when nobody opens the website.
		$lock = GuardNgin_Lock::take();
		if ( $lock && ! GuardNgin_Pace::settle() ) {
			// join 1517: the website still rests from the last question. The next request looks again, as in a round.
			GuardNgin_Lock::give( $lock );
			GuardNgin_Clock::at( self::TIMER, time() + (int) ceil( GuardNgin_Pace::wait() ) );
			return;
		}
		if ( $lock ) {
			GuardNgin_Job::clock();
			$pause = false;
			try {
				if ( self::is_after() ) {
					$pause = self::after();
				} elseif ( 'stopped' === self::state()['phase'] ) {
					self::clear(); // PHP was killed in stop(): its copies and this timer are still there.
				} else {
					$pause = ! empty( self::part()['dumb'] );
				}
			} finally {
				GuardNgin_Job::clock( null );
				GuardNgin_Lock::give( $lock );
			}
			wp_next_scheduled( self::TIMER ) && GuardNgin_Clock::at( self::TIMER, time() + ( $pause ? 2 * MINUTE_IN_SECONDS : GuardNgin_Clock::BREATH ) ); // lane 156
		}
	}

	/**
	 * Test some addresses. After the last one Redirection is switched off, when everything is the same. The caller has the lock.
	 *
	 * @return array See state(), and message at the end.
	 */
	public static function part() {
		global $wpdb;
		$is    = self::state();
		$table = GuardNgin_Redirects::table();
		$until = time() + self::PIECE;
		$begun = 'ready' === $is['phase'];
		if ( ! in_array( $is['phase'], array( 'test', 'ready' ), true ) ) {
			return $is;
		}
		if ( 'one' !== self::here() || self::sum() !== $is['sum'] ) {
			self::clear();
			self::fresh( array( 'phase' => 'stuck', 'why' => 'Somebody changed something in Redirection during the test. Nothing was switched. Start again.' ) );
			return self::state();
		}
		$first = true;
		$wait  = false;
		// lane 156: the timer asks one address after the other, so it also takes one redirect after the other.
		$size = wp_doing_cron() ? 1 : 3;
		while ( ! $wait && 'test' === $is['phase'] && time() < $until && GuardNgin_Job::more() ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE active = 2 AND tested IS NULL ORDER BY id LIMIT %d", $size ) ); // phpcs:ignore WordPress.DB
			if ( ! $rows ) {
				$is['phase']  = $is['nbad'] ? 'stuck' : 'ready';
				$is['why']    = $is['nbad'] ? self::verdict( $is ) : '';
				$is['silent'] = $is['nbad'] ? self::silent( $is ) : $is['silent'];
				break;
			}
			$all = self::compare( $rows );
			// lane 156: no answer in time is no other answer. Such a redirect is asked again, as the first one of the next piece: there it has
			// the whole time. Only the third time counts, and then the test ends: one that gives no answer is enough for Redirection to stay.
			$dumb = array_filter( array_column( $all, 'dumb', 'id' ) );
			if ( $first ) {
				$is['dumb'] = $dumb ? $is['dumb'] + 1 : 0;
			}
			$first = false;
			$stop  = $is['dumb'] > 2;
			$wait  = $dumb && ! $stop;
			if ( $wait ) {
				$all  = array_diff_key( $all, $dumb );
				$rows = array_filter(
					$rows,
					static function ( $row ) use ( $all ) {
						return isset( $all[ $row->id ] );
					}
				);
			}
			self::let_in(
				array_filter(
					$rows,
					static function ( $row ) use ( $all ) {
						return ! $all[ $row->id ]['bad'];
					}
				)
			);
			foreach ( $all as $id => $r ) {
				$r['bad'] = $r['bad'] ? $r['bad'] : ( $r['dumb'] ? $r['dumb'] : null ); // The same error with both lists: it was never compared.
				++$is['done'];
				if ( $r['bad'] ) {
					++$is['nbad'];
					count( $is['bad'] ) < 30 && $is['bad'][] = $r['bad'];
				}
				$wpdb->update( $table, array( 'tested' => gmdate( 'Y-m-d H:i:s' ), 'early' => $r['early'], 'fault' => $r['bad'] ? 'differs' : '' ), array( 'id' => $id ) );
			}
			if ( $is['nbad'] >= 30 || ( $stop && $is['nbad'] ) ) {
				$is['phase']  = 'stuck';
				$is['why']    = self::verdict( $is );
				$is['silent'] = self::silent( $is );
			}
			$is['dumb'] = $stop ? 0 : $is['dumb'];
			self::keep( array_intersect_key( $is, array_flip( array( 'done', 'bad', 'nbad', 'phase', 'why', 'dumb', 'silent' ) ) ) );
		}
		self::keep( array_intersect_key( $is, array_flip( array( 'done', 'bad', 'nbad', 'phase', 'why', 'dumb', 'silent' ) ) ) );
		// The change has a test of its own. Without enough time for it, it is the next piece.
		if ( 'ready' === $is['phase'] && ( $begun || time() < $until - self::PIECE / 2 ) ) {
			$r = GuardNgin_Fixes::apply( 'redirect-move', $is['by'] );
			return array( 'message' => $r['message'], 'ok' => $r['ok'] ) + self::state();
		}
		return self::state();
	}

	/**
	 * Ask the addresses of some redirects, with Redirection and with the copies.
	 *
	 * @param array $rows Redirects.
	 * @return array Id => id, early, bad = array( address, before, after ) or null, dumb = the same when the website gave no good answer.
	 */
	private static function compare( $rows ) {
		$ask  = array();
		$mark = array();
		foreach ( $rows as $row ) {
			foreach ( self::examples( $row ) as $n => $url ) {
				'0' === (string) $n && $mark[ $row->id ] = self::mark( $row, $url ); // lane 156
				$ask[ $row->id . ' ' . $n . ' a' ] = array( GuardNgin_Redirects::absolute( $url ), '', true );
				$ask[ $row->id . ' ' . $n . ' b' ] = array( GuardNgin_Redirects::absolute( $url ), 'only', true );
			}
		}
		$is  = GuardNgin_Redirect_Test::ask( $ask );
		$out = array();
		$was = get_option( self::BEFORE ); // lane 156
		$old = $was;
		foreach ( $rows as $row ) {
			$out[ $row->id ] = array( 'id' => (int) $row->id, 'early' => (int) $row->early, 'bad' => null, 'dumb' => null );
			foreach ( $ask as $key => $one ) {
				list( $id, $n, $side ) = explode( ' ', $key );
				if ( (int) $id !== (int) $row->id || 'a' !== $side ) {
					continue;
				}
				$a = $is[ $key ];
				$b = $is[ "$id $n b" ];
				if ( ! self::same( $a, $b ) ) {
					// One slow answer is no difference.
					$again = GuardNgin_Redirect_Test::ask( array( array( $one[0], '', true ), array( $one[0], 'only', true ) ) );
					$a     = $again[0];
					$b     = $again[1];
				}
				if ( ! $out[ $row->id ]['dumb'] && self::dumb( $a, $b ) ) {
					$out[ $row->id ]['dumb'] = array( GuardNgin_Redirect_Test::read( $one[0] ), self::text( $a ), self::text( $b ) );
				}
				if ( '0' === $n && isset( $was[ $row->id ] ) ) {
					$was[ $row->id ] = array( 'code' => $a['code'], 'to' => $a['to'], 'by' => strtolower( $a['by'] ), 'mark' => $mark[ $row->id ] );
				}
				if ( ! self::same( $a, $b ) ) {
					$out[ $row->id ]['bad'] = array( GuardNgin_Redirect_Test::read( $one[0] ), self::text( $a ), self::text( $b ) );
				}
				if ( 2 === (int) $row->early && 'one' === $row->kind && 0 === strpos( $b['page'], 'no' ) ) {
					// There is no page, so nobody has to look before every page.
					$out[ $row->id ]['early'] = 0;
				}
			}
			if ( ! $out[ $row->id ]['bad'] && 2 === $out[ $row->id ]['early'] ) {
				$out[ $row->id ]['early'] = 1;
			}
		}
		$was !== $old && update_option( self::BEFORE, $was, false );
		return $out;
	}

	/**
	 * lane 156: no answer, or the error of a busy server. An error that GuardNgin or Redirection gives on purpose is an answer.
	 *
	 * @param array $a With Redirection.
	 * @param array $b With GuardNgin.
	 * @return bool
	 */
	private static function dumb( $a, $b ) {
		return ! $a['code'] || ! $b['code'] || ( $a['code'] >= 500 && ( $b['code'] < 500 || '' === $b['page'] ) ) || ( $b['code'] >= 500 && '' === $b['page'] );
	}

	/** What text() says when nothing came back. */
	const SILENT = 'no answer';

	/**
	 * Did the last try fail only because the website gave no answer in time? See soon().
	 * A try of 1.5.15 counted a missing answer as another answer, and its words are known here too.
	 *
	 * @param array $is State.
	 * @return bool
	 */
	public static function is_silent( $is ) {
		foreach ( $is['bad'] as $one ) {
			if ( self::SILENT !== $one[1] && self::SILENT !== $one[2] ) {
				return false;
			}
		}
		return $is['bad'] || 1 === preg_match( '~ gave no answer in time| (?:answered|answers) no answer | and not no answer\b~', $is['why'] );
	}

	/** So many tries that fail only for a missing answer come one check after the other. Then a week of rest, as after a real difference. */
	const SILENTS = 3;

	/**
	 * How many tries one after the other failed only for a missing answer, with this one?
	 *
	 * @param array $is How it ended: bad and why.
	 * @return int
	 */
	private static function silent( $is ) {
		return self::is_silent( $is ) ? self::state()['silent'] + 1 : 0;
	}

	/**
	 * Is the next try in the next check? After a real difference, and after some tries without an answer, it is after a week.
	 *
	 * @param array $is State.
	 * @return bool
	 */
	public static function soon( $is ) {
		return $is['silent'] < self::SILENTS && self::is_silent( $is );
	}

	/**
	 * What came back from an address that could not be compared, for a person.
	 *
	 * @param array $one Address, with Redirection, with GuardNgin.
	 * @return string Empty = there were two answers, and they are different.
	 */
	public static function unasked( $one ) {
		return in_array( self::SILENT, array( $one[1], $one[2] ), true ) ? 'no answer in time' : ( $one[1] === $one[2] ? 'error ' . $one[1] : '' );
	}

	/**
	 * Why does Redirection stay after a test that did not work?
	 *
	 * @param array $is State.
	 * @return string
	 */
	public static function verdict( $is ) {
		$end = ' Redirection stays on, and nothing was changed for visitors.';
		if ( ! $is['bad'] ) {
			return $is['why'];
		}
		if ( self::is_silent( $is ) ) {
			return 'The website gave no answer in time, so GuardNgin could not compare every address.' . $end;
		}
		if ( ! in_array( '', array_map( array( __CLASS__, 'unasked' ), $is['bad'] ), true ) ) {
			return 'The website answered with an error, so GuardNgin could not compare every address.' . $end;
		}
		return ( $is['nbad'] >= 30 ? 'Many addresses answer in another way with GuardNgin, so the test was stopped.' : 'Not every address answers the same with GuardNgin.' ) . $end;
	}

	/**
	 * An address and its two answers, for a person. A missing answer is not called another answer.
	 *
	 * @param string $url  Address.
	 * @param string $want Answer that it should give, from text() or in words.
	 * @param string $got  Answer that came.
	 * @param string $verb answers or answered.
	 * @return string
	 */
	private static function differs( $url, $want, $got, $verb ) {
		return in_array( self::SILENT, array( $want, $got ), true ) ? $url . ' gave no answer in time' : "$url $verb $got" . ( $got === $want ? '' : " and not $want" );
	}

	/**
	 * Visitors who come from an advertisement: gclid and utm_source are a query, and a redirect that allows none does not answer them. Copies
	 * of such redirects let them in ("track": these tags do not count, and the new address gets them), but only when nothing else can be meant
	 * and the test of the address with a tag is good. Else they stay as they are in Redirection.
	 *
	 * @param array $rows Redirects that were compared.
	 */
	private static function let_in( $rows ) {
		global $wpdb;
		$g    = 'GuardNgin_Redirects';
		$t    = 'GuardNgin_Redirect_Test';
		$set  = static function ( $row, $query ) use ( $wpdb, $g ) {
			$wpdb->update( $g::table(), array( 'query' => $query ), array( 'id' => $row->id ) );
		};
		$rows = array_filter(
			$rows,
			static function ( $row ) use ( $g, $t ) {
				// "track" without a query is from a test that broke off.
				return 'one' === $row->kind && in_array( $row->query, array( 'exact', 'order', 'track' ), true ) && $row->code >= 300 && $row->code < 400
					&& ! strpos( $row->old . $row->new, '?' ) && $g::is_own( $g::absolute( $row->new ) ) && $t::page( $row->old ) !== $t::page( $row->new );
			}
		);
		// Any other one for this address: a person wanted a difference.
		$others = $rows ? (array) $wpdb->get_results( 'SELECT id, old, kind FROM `' . $g::table() . '`' ) : array(); // phpcs:ignore WordPress.DB
		foreach ( $rows as $n => $row ) {
			foreach ( $others as $other ) {
				if ( (int) $other->id !== (int) $row->id && self::touches( $other, $g::parts( $row->old )[0] ) ) {
					unset( $rows[ $n ] );
					break;
				}
			}
		}
		$ask = array();
		foreach ( $rows as $row ) {
			$set( $row, 'track' );
			$ask[ $row->id ] = array( $g::absolute( $row->old . '?' . self::TAG ), '', true );
		}
		// Only when nobody answers them now. A page that they see stays.
		$now  = $t::ask( $ask );
		$ways = $rows ? self::ways( $rows ) : array();
		foreach ( $rows as $row ) {
			$a = $ways[ $row->id . ' ' ];
			$b = $ways[ $row->id . ' ' . self::TAG ];
			if ( 404 !== $now[ $row->id ]['code'] || ! $a || ! $b || $a[0] !== $b[0] || array_values( array_diff( $b[1], $g::query( self::TAG ) ) ) !== $a[1] ) {
				$set( $row, 'track' === $row->query ? 'exact' : $row->query );
			}
		}
	}

	/**
	 * Can this redirect have something to do with an address, whatever its query is?
	 *
	 * @param object $row  Redirect or pattern.
	 * @param string $path Path, from parts().
	 * @return bool
	 */
	private static function touches( $row, $path ) {
		$g = 'GuardNgin_Redirects';
		if ( 'regex' !== $row->kind ) {
			return $g::fits( (object) array( 'old' => strtok( $row->old, '?' ), 'kind' => $row->kind, 'query' => 'any', 'strict' => 0 ), $path, '' );
		}
		// Without what it says about the query. A pattern that is none after the cut counts too.
		foreach ( array( $row->old, preg_split( '~\\\\\\?|\\[\\?|%3F~i', $row->old )[0] ) as $text ) {
			$text = $g::pattern( (object) array( 'old' => $text, 'strict' => 0 ) );
			if ( 0 !== @preg_match( $text, $path ) || 0 !== @preg_match( $text, $path . '?' . self::TAG ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				return true;
			}
		}
		$name = $g::small( trim( $path, '/' ) );
		return '' === $name || false !== strpos( $g::small( str_replace( '\\', '', rawurldecode( $row->old ) ) ), $name );
	}

	/**
	 * Where does a visitor of these redirects end, without a tag and with one?
	 *
	 * @param array $rows Redirects.
	 * @return array "id query" => page and query at the end. False = it does not open, leaves this website, or comes back to the old address.
	 */
	private static function ways( $rows ) {
		$g   = 'GuardNgin_Redirects';
		$t   = 'GuardNgin_Redirect_Test';
		$out = array();
		$at  = array();
		$own = array();
		foreach ( $rows as $row ) {
			foreach ( array( '', self::TAG ) as $query ) {
				$at[ $row->id . ' ' . $query ]  = $g::absolute( $row->old . ( '' === $query ? '' : '?' . $query ) );
				$own[ $row->id . ' ' . $query ] = $t::page( $row->old );
			}
		}
		for ( $i = 0; $at && $i <= $t::HOPS; $i++ ) {
			$is = $t::ask(
				array_map(
					static function ( $url ) {
						return array( $url, 'only', true );
					},
					$at
				)
			);
			foreach ( $is as $key => $one ) {
				$to = (string) strtok( $one['to'], '#' );
				if ( $i && $one['code'] >= 200 && $one['code'] < 300 ) {
					$out[ $key ] = array( $t::page( $at[ $key ] ), $g::query( $g::parts( $at[ $key ] )[1] ) );
				} elseif ( '' !== $to && $g::is_own( $to ) && $t::page( $to ) !== $own[ $key ] ) {
					$at[ $key ] = $to;
					continue;
				} else {
					$out[ $key ] = false;
				}
				unset( $at[ $key ] );
			}
		}
		return $out + array_fill_keys( array_keys( $own ), false );
	}

	/**
	 * lane 156: a new address, written in one way, so that two can be compared.
	 *
	 * @param string $to Address.
	 * @return string
	 */
	private static function target( $to ) {
		if ( '' === $to ) {
			return '';
		}
		$query = explode( '#', $to, 2 );
		$parts = GuardNgin_Redirects::parts( $to );
		return strtolower( preg_replace( '~^(https?://[^/?#]+).*$~is', '$1', $to ) ) . ' ' . $parts[0] . ' ' . rawurldecode( $parts[1] ) . ' ' . ( isset( $query[1] ) ? $query[1] : '' );
	}

	/**
	 * Is this the same answer?
	 *
	 * @param array $a With Redirection.
	 * @param array $b With GuardNgin.
	 * @return bool
	 */
	public static function same( $a, $b ) {
		if ( ! $a['code'] || $a['code'] !== $b['code'] || self::target( $a['to'] ) !== self::target( $b['to'] ) ) {
			return false;
		}
		// The header has to have worked: without its answer the second one was from Redirection too.
		return '' !== $b['page'] || ( 'redirection' !== strtolower( $a['by'] ) && '' === $a['by'] && '' === $b['by'] );
	}

	/**
	 * An answer for a person.
	 *
	 * @param array $is Answer.
	 * @return string
	 */
	private static function text( $is ) {
		return $is['code'] ? $is['code'] . ( '' === $is['to'] ? '' : ' to ' . GuardNgin_Redirect_Test::read( $is['to'] ) ) : self::SILENT;
	}

	// ---------------------------------------------------------------- Switch.

	/**
	 * The fix "redirect-move": the copies on, Redirection off.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function go() {
		$is = self::state();
		if ( 'ready' !== $is['phase'] || 'one' !== self::here() || self::sum() !== $is['sum'] ) {
			return array( 'ok' => false, 'message' => 'The test is not finished, or Redirection was changed since. Nothing was switched.' );
		}
		$wide = self::wide( self::read() );
		if ( '' !== $wide ) {
			return array( 'ok' => false, 'message' => 'Redirection stays, because ' . $wide . '. Nothing was switched.' ); // lane 156
		}
		$old = array( 'plugin' => self::PLUGIN );
		$new = array( 'redirects' => $is['all'], 'off' => self::off_here() );
		if ( ! GuardNgin_Fixes::note( $old, $new ) ) {
			return array( 'ok' => false, 'message' => 'The database did not take the note for the way back, so nothing was switched.' );
		}
		return self::finish( $old, $new, false );
	}

	/**
	 * How many copies stay off?
	 *
	 * @return int
	 */
	private static function off_here() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . GuardNgin_Redirects::table() . '` WHERE active = 3' ); // phpcs:ignore WordPress.DB
	}

	/**
	 * What GuardNgin has now, for a person. So nobody looks for one that is missing.
	 *
	 * @param int $on  Redirects at work.
	 * @param int $off Those that were taken over and are off.
	 * @return string
	 */
	public static function has( $on, $off ) {
		if ( ! $on && ! $off ) {
			return 'The plugin Redirection had no redirects.'; // lane 156
		}
		$text = 'GuardNgin has ' . $on . ( 1 === $on ? ' redirect' : ' redirects' ) . ' of Redirection now.';
		return $off ? $text . ' ' . $off . ( $on ? ' more' : '' ) . ( 1 === $off ? ' is' : ' are' ) . ' in the list but switched off, because ' . ( 1 === $off ? 'it' : 'they' ) . ' did nothing in Redirection either.' : $text;
	}

	/**
	 * Do it, or bring it to its end after PHP was killed. Can run as often as it wants.
	 *
	 * @param array $old  Not used.
	 * @param array $new  How many.
	 * @param bool  $back It broke off every time: only go back.
	 * @return array ok, message, old, new.
	 */
	public static function finish( $old, $new, $back ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		if ( $back || doing_action( 'deactivate_' . GUARDNGIN_BASENAME ) ) {
			// Or GuardNgin itself is switched off now: then Redirection has to go on with it. See release() too.
			return self::back( 'The change broke off.' );
		}
		if ( '' !== self::here() ) {
			$wide = self::wide( self::read() );
			if ( '' !== $wide ) {
				return self::back( 'The change broke off, because ' . $wide . '.' ); // lane 156
			}
		}
		self::turn( true );
		$stop = '';
		if ( '' !== self::here() ) {
			$stop = GuardNgin_Plugin_List::change(
				static function () {
					deactivate_plugins( self::PLUGIN );
				}
			)['stop'];
		}
		if ( $stop || '' !== self::here() ) {
			return self::back( $stop ? $stop : 'Redirection could not be switched off.' );
		}
		$bad = self::proof();
		if ( $bad ) {
			return self::back( 'After the change ' . self::differs( $bad[0], $bad[1], $bad[2], 'answered' ) . '.' );
		}
		$table = GuardNgin_Redirects::table();
		$tags  = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM `$table` WHERE active = 1 AND made = 'move' AND query = 'track'" ); // phpcs:ignore WordPress.DB
		// See over(). Without this line in the database nothing is lost: the tables of Redirection only stay.
		self::keep( array( 'phase' => 'done', 'bad' => array(), 'why' => '', 'proved' => 0, 'at' => 0, 'dumb' => 0, 'wrong' => '' ) );
		GuardNgin_Clock::at( self::TIMER, time() + GuardNgin_Clock::BREATH ); // lane 156: after()
		return array(
			'ok'      => true,
			'message' => self::has( (int) $new['redirects'], isset( $new['off'] ) ? (int) $new['off'] : 0 ) . ' Every address answers as before, and Redirection is off.' . ( $tags ? ' ' . $tags . ( 1 === $tags ? ' redirect works' : ' redirects work' ) . ' for visitors from advertisements too now (gclid, utm_source and other such tags). They found nothing there before.' : '' ) . ' GuardNgin tests its addresses once more, and then the plugin goes by itself, with a copy.',
			'old'     => array( 'plugin' => self::PLUGIN ),
			'new'     => $new,
		);
	}

	/**
	 * The copies begin to work, or they wait again.
	 *
	 * @param bool $on On.
	 */
	private static function turn( $on ) {
		GuardNgin_Redirect_List::change(
			static function () use ( $on ) {
				global $wpdb;
				$table = GuardNgin_Redirects::table();
				$wpdb->query( $on ? "UPDATE `$table` SET active = IF(active = 2, 1, 0) WHERE active > 1" : "UPDATE `$table` SET active = IF(active = 1, 2, 3) WHERE active < 2 AND made = 'move'" ); // phpcs:ignore WordPress.DB
			}
		);
	}

	/**
	 * Go back: Redirection first, then the copies wait again.
	 *
	 * @param string $why Reason.
	 * @return array ok, message.
	 */
	private static function back( $why ) {
		if ( '' === self::here() ) {
			$r = self::switch_on();
			if ( '' !== $r ) {
				return array( 'ok' => false, 'message' => $why . ' And Redirection could not be switched on again: ' . $r . ' So the redirects of GuardNgin stay on.' );
			}
		}
		self::turn( false );
		self::keep( array( 'phase' => 'stuck', 'why' => $why . ' Redirection is on again, as before.', 'silent' => self::silent( array( 'bad' => array(), 'why' => $why ) ) ) );
		return array( 'ok' => false, 'message' => $why . ' So Redirection is on again, as before.' );
	}

	/** lane 156: when PHP ends while Redirection is switched on, so often it is tried. */
	const TRIES = 2;

	/**
	 * GuardNgin is switched off. Did PHP die in the middle of the change before? Then none of the two would have the redirects, so Redirection
	 * goes on. Not now: WordPress writes its list of plugins at the end of this, as the list was before. And the lock of the PHP that
	 * died can still be there, so finish() does not always come. The line in History stays open then: when GuardNgin is on again, it goes on.
	 *
	 * @return bool Is there something to do at the end of the request?
	 */
	public static function release() {
		foreach ( GuardNgin_Fix_Log::log() as $line ) {
			if ( 'redirect-move' === $line['fix'] && isset( $line['open'] ) ) {
				register_shutdown_function( array( __CLASS__, 'leave' ) );
				return true;
			}
		}
		return false;
	}

	/** See release(). */
	public static function leave() {
		GuardNgin_Lock::fresh( 'active_plugins' );
		'' === self::here() && GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/' . self::PLUGIN ) && self::switch_on();
	}

	/**
	 * Switch Redirection on. lane 156: a plugin with an error can end PHP in here, and then the next check would end at the same place, and
	 * every one after it. So each try is written down first.
	 *
	 * @return string Empty, or why it did not work.
	 */
	private static function switch_on() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		if ( ! GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/' . self::PLUGIN ) ) {
			return 'it is not installed any more.';
		}
		$is = self::state();
		if ( $is['tries'] >= self::TRIES ) {
			self::keep( array( 'time' => $is['time'], 'tries' => 0 ) );
			return 'PHP stopped ' . self::TRIES . ' times while it was switched on.';
		}
		self::keep( array( 'time' => $is['time'], 'tries' => $is['tries'] + 1 ) );
		$r = GuardNgin_Plugin_List::change(
			static function () {
				return activate_plugin( self::PLUGIN );
			},
			true
		)['r'];
		self::keep( array( 'time' => $is['time'], 'tries' => 0 ) );
		return is_wp_error( $r ) ? GuardNgin_Text::short( $r->get_error_message() ) : ( '' === self::here() ? 'WordPress did not take it.' : '' );
	}

	/**
	 * Ask some addresses as a visitor: is the answer the one of the copies?
	 *
	 * lane 156: the timer asks one after the other, as many as it has time for, and at least one. after() asks them all, in more requests.
	 *
	 * @return array|null Address, expected, answered. Null = all is well.
	 */
	private static function proof() {
		global $wpdb;
		$table = GuardNgin_Redirects::table();
		// All kinds first, then some from everywhere.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE active = 1 AND made = 'move' ORDER BY kind = 'one', CRC32(id) LIMIT %d", self::LAST ) ); // phpcs:ignore WordPress.DB
		$ask  = array();
		foreach ( $rows as $row ) {
			foreach ( array_slice( self::examples( $row ), 0, 1 ) as $url ) {
				$ask[] = array( GuardNgin_Redirects::absolute( $url ), 'only', true );
				$ask[] = array( GuardNgin_Redirects::absolute( $url ), '', true );
			}
		}
		$done = false;
		foreach ( array_chunk( $ask, wp_doing_cron() ? 2 : max( 2, count( $ask ) ) ) as $part ) {
			if ( $done && ! GuardNgin_Job::more() ) {
				break;
			}
			$is = GuardNgin_Redirect_Test::ask( $part );
			foreach ( $part as $n => $one ) {
				if ( $n % 2 ) {
					continue;
				}
				if ( $done && wp_doing_cron() && ( ! $is[ $n ]['code'] || ! $is[ $n + 1 ]['code'] ) ) {
					return null; // The time was over in the middle of it.
				}
				list( $want, $got ) = self::settle( $one[0], $is[ $n ], $is[ $n + 1 ] );
				if ( ! self::equal( $want, $got ) ) {
					return array( GuardNgin_Redirect_Test::read( $one[0] ), self::text( $want ), self::text( $got ) );
				}
				if ( $got['code'] >= 500 && '' === $want['page'] ) {
					return array( GuardNgin_Redirect_Test::read( $one[0] ), self::text( $want ), self::text( $got ) ); // The whole website does not work.
				}
				$done = true;
			}
		}
		return null;
	}

	/**
	 * Two answers that are not the same: ask again. A cache of PHP can have the old list of plugins for two seconds.
	 *
	 * @param string $url  Address.
	 * @param array  $want Answer of the copies.
	 * @param array  $got  Answer for a visitor.
	 * @return array Both of them.
	 */
	private static function settle( $url, $want, $got ) {
		for ( $try = 0; $try < 3 && ! self::equal( $want, $got ); $try++ ) {
			self::pause();
			list( $want, $got ) = GuardNgin_Redirect_Test::ask( array( array( $url, 'only', true ), array( $url, '', true ) ) );
		}
		return array( $want, $got );
	}

	/**
	 * Lane 156: is this the answer of a redirect of GuardNgin? WordPress sends people on too, when it guesses an address.
	 *
	 * @param object $row Redirect.
	 * @param array  $got Answer.
	 * @return bool
	 */
	private static function works( $row, $got ) {
		$code = (int) $row->code;
		if ( ! $code ) {
			return true; // "Leave this address alone."
		}
		// Another redirect can come before a pattern.
		if ( 200 === $got['code'] && 'one' === $row->kind && ! $row->early ) {
			return true; // It is only for "not found", and there is a page.
		}
		$same = 'one' === $row->kind ? $code === $got['code'] : $got['code'] >= 300;
		return $same && ( $got['code'] >= 400 || ( '' !== $got['to'] && in_array( strtolower( $got['by'] ), array( '', 'guardngin' ), true ) ) );
	}

	/**
	 * The same code and the same new address, and not from Redirection.
	 *
	 * @param array $a Answer.
	 * @param array $b Answer.
	 * @return bool
	 */
	private static function equal( $a, $b ) {
		return $a['code'] && $a['code'] === $b['code'] && $a['to'] === $b['to'] && $a['by'] === $b['by'];
	}

	/** Wait a moment. */
	private static function pause() {
		isset( $GLOBALS['slept'] ) || sleep( 2 );
	}

	/**
	 * What came from Redirection and is in its list too. Whoever deletes the plugin deletes its list with it, and when it is installed
	 * again, it is empty.
	 *
	 * @return array both = ids here, all = how many came from there.
	 */
	private static function both() {
		global $wpdb;
		$there = array();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table( 'items' ) ) ) ) ) {
			foreach ( self::read()['rows'] as $row ) {
				$there[ $row->ref . ' ' . $row->old ] = 1;
			}
		}
		$rows = (array) $wpdb->get_results( 'SELECT id, ref, old FROM `' . GuardNgin_Redirects::table() . "` WHERE made = 'move'" ); // phpcs:ignore WordPress.DB
		$both = array();
		foreach ( $rows as $row ) {
			if ( isset( $there[ $row->ref . ' ' . $row->old ] ) ) {
				$both[] = (int) $row->id;
			}
		}
		return array( 'both' => $both, 'all' => count( $rows ), 'list' => count( $there ) );
	}

	/**
	 * Undo: Redirection on, and what came from it goes. What was added or changed since stays, and what Redirection does not have any
	 * more, too.
	 *
	 * @param bool $press lane 156: does a person press it now? Else it goes on with one that broke off.
	 * @return array ok, message.
	 */
	public static function undo( $press = true ) {
		$no = static function ( $text, $dead = '' ) {
			self::state()['undoing'] && self::keep( array( 'time' => self::state()['time'], 'undoing' => 0, 'dead' => $dead ) );
			return array( 'ok' => false, 'message' => $text );
		};
		if ( GuardNgin_Sight::gone( WP_PLUGIN_DIR . '/' . self::PLUGIN ) ) {
			// lane 156: the deletion has an Undo of its own, and that one has to come first.
			return $no( 'The plugin Redirection is deleted, so nothing was changed. Undo its deletion first, that is a line of its own in History. The redirects stay in GuardNgin, and they work.' );
		}
		$is = self::both();
		// Broken off after the redirects went: then only those are left here that Redirection does not have any more.
		$half = self::state()['undoing'] || 'undone' === self::state()['phase'];
		if ( $is['all'] && ! $is['both'] && ! ( $half && $is['list'] ) ) {
			return $no( 'The list of Redirection is not there any more, so nothing was changed. The redirects stay in GuardNgin, and they work.' );
		}
		// lane 156: written down first. When PHP is stopped in the middle, both lists are on, and GuardNgin_Redirect_Auto brings it to its end.
		self::keep( array( 'time' => self::state()['time'], 'undoing' => 1, 'dead' => '' ) + ( $press ? array( 'tries' => 0 ) : array() ) );
		if ( '' === self::here() ) {
			$r = self::switch_on();
			if ( '' !== $r ) {
				return $no( 'Redirection could not be switched on: ' . $r . ' The redirects stay in GuardNgin, and they work.', $r );
			}
		}
		$n = (int) GuardNgin_Redirect_List::change(
			static function () use ( $is ) {
				global $wpdb;
				$table = GuardNgin_Redirects::table();
				$n     = 0;
				foreach ( array_chunk( $is['both'], 500 ) as $part ) {
					$n += (int) $wpdb->query( "DELETE FROM `$table` WHERE made = 'move' AND id IN (" . implode( ',', $part ) . ')' ); // phpcs:ignore WordPress.DB
				}
				return $n;
			}
		);
		$more = $is['all'] - count( $is['both'] );
		$by   = self::state()['by'];
		self::clear();
		self::fresh( array( 'phase' => 'undone', 'by' => $by ) ); // lane 156: GuardNgin does not take it over again by itself.
		return array( 'ok' => true, 'message' => 'Redirection is on again and has its list as before. ' . ( $half ? 'The redirects that came from it are' : $n . ( 1 === $n ? ' redirect that came from it is' : ' redirects that came from it are' ) ) . ' gone here. ' . ( $more ? $more . ' that Redirection does not have any more ' . ( 1 === $more ? 'stays' : 'stay' ) . ' here. ' : '' ) . 'What was added or changed in GuardNgin since then stays, but Redirection answers first.' );
	}
}
