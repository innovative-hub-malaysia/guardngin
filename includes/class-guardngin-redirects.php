<?php
/**
 * Redirects: an old address that does not exist any more sends the visitor to the new one.
 *
 * This file is in every request, so it is small. The list, its tests, the page and everything else are in the classes
 * "redirect-*", and they are loaded only when somebody works with the list.
 *
 * Speed: the hook is template_redirect, where WordPress knows already if it has a page. When it has one, nothing is asked, except
 * for the few redirects that stand in front of a page ("early", they come only from the Redirection plugin). When it has none, one
 * question with an index gets everything that can fit: the address, the address with its query, and every folder above it.
 *
 * What fits is decided here and not in the database: large and small letters, the slash at the end and the query can count or not.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Redirects
 */
class GuardNgin_Redirects {

	/**
	 * Option, loaded by WordPress with the others: v = version of the tables, n = redirects that are on, early = keys of redirects in front of a
	 * page (true = too many to keep here), regex = are there any patterns, rough = a change is not finished: ask always, seed = for look(),
	 * since = addresses are counted since then.
	 */
	const OPTION = 'guardngin_redirects';

	/** Version of the tables. */
	const TABLES = 1;

	/** Header of a request of GuardNgin to its own website, see look(). And the one of the answer. */
	const HEADER = 'X-GuardNgin-Look';
	const ANSWER = 'X-GuardNgin-Page';

	/** Kinds: this address, everything below it to one address, everything below it and the rest of the address goes along, a pattern. */
	const KINDS = array( 'one', 'all', 'rest', 'regex' );

	/** Timer: the test of the move from Redirection goes on when nobody looks at the page. */
	const MOVE = 'guardngin_redirect_move_on';

	/** Before everything else on this hook: WordPress guesses addresses there itself at 10, language plugins at 4. */
	const FIRST = -1000;

	/** Parts of a query that only say where the visitor came from. */
	const TRACK = '~^(utm_\w+|gclid|gbraid|wbraid|gad_\w+|gclsrc|dclid|fbclid|msclkid|yclid|twclid|ttclid|igshid|mc_[ce]id|_ga|_gl|srsltid|li_fat_id|epik|hsa_\w+|_hs\w+|vero_id|mkt_tok)$~i';

	/**
	 * Who asks, by what the program says about itself. Also for the database, which has no "not followed by": so "bot" has its end with it, and
	 * the phones of CUBOT are taken out before. Small letters, and no quotes.
	 */
	const BROWSER = '^(Mozilla|Opera)/.{12}';
	const ROBOT   = 'bot([^a-z]|$)|crawl|spider|slurp|scan|monitor|preview|externalhit|lighthouse|compatible; [a-ln-z]|https?://';
	const PROGRAM = 'headless|phantomjs|puppeteer|playwright|python|curl/|wget/|okhttp|go-http';

	/** What nobody types and no page links: programs, parts of WordPress, sitemaps under any name, phone links. /index.php/about/ is a real one. */
	const SCAN = '~\.(php\d?|env|sql|zip|gz|tar|rar|bak|old|git|ya?ml|json|aspx?|jsp|cgi|ini|log|sh|swp|shtml|js|map|action|do)$|(?<!/index)\.php\d?/|/\.|^(/[^/]+)?/(wp-admin|wp-includes|wp-json|wp-login|wp-content/(plugins|themes)|xmlrpc|cgi-bin|vendor|phpmyadmin|administrator|admin|owa|ecp)(/|$)|/[^/]*site[-_]?map[^/]*\.(xml|txt|html?)$|wlwmanifest|apple-touch-icon|browserconfig|(ads|app-ads|llms|security|humans)\.txt$|author=|<|%3C|%00|/(tel|mailto|sms|callto|javascript)(:|%3a)~i';

	/** Names of folders that robots try alone. A page can have such a name, so they are in the list on the page of the redirects. */
	const GUESS = '~^/(blog/)?(wp|wordpress|new|old|bk|bc|backup)/?$~i';

	/** Longest address that is looked at. */
	const LONG = 2000;

	/** The address as it was asked for, before another plugin changes it. @var string */
	private static $asked = '';

	/** What this request may look at: "", none = no redirect works, only = Redirection steps back and the ones that wait work. @var string */
	private static $look = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		self::$asked = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore WordPress.Security -- only compared.
		self::$look  = self::looks();
		if ( self::$look && ! defined( 'REDIRECTION_DISABLE' ) ) {
			// Its own switch, for this request only. GuardNgin comes first in the alphabet. Where it does not, the filter below is enough.
			define( 'REDIRECTION_DISABLE', true );
		}
		if ( self::$look ) {
			add_filter( 'redirection_url_source', '__return_empty_string', PHP_INT_MAX );
		}
		add_action( 'template_redirect', GuardNgin_Quiet::hook( array( __CLASS__, 'go' ) ), self::FIRST );
		// The last one: whoever wanted to send this visitor somewhere has done it.
		add_action( 'template_redirect', GuardNgin_Quiet::hook( array( __CLASS__, 'missed' ) ), PHP_INT_MAX );
		add_action( 'pre_post_update', GuardNgin_Quiet::hook( static function ( $id ) {
			self::load() && GuardNgin_Redirect_Slugs::before_post( $id );
		} ) );
		add_action( 'wp_after_insert_post', GuardNgin_Quiet::hook( static function ( $id, $post ) {
			self::load() && GuardNgin_Redirect_Slugs::after_post( $post );
		} ), 100, 2 );
		add_action( 'edit_terms', GuardNgin_Quiet::hook( static function ( $id, $taxonomy ) {
			self::load() && GuardNgin_Redirect_Slugs::before_term( $id, $taxonomy );
		} ), 10, 2 );
		add_action( 'edited_term', GuardNgin_Quiet::hook( static function ( $id, $tt, $taxonomy ) {
			self::load() && GuardNgin_Redirect_Slugs::after_term( $id, $taxonomy );
		} ), 100, 3 );
		add_action( 'rest_api_init', GuardNgin_Quiet::hook( static function () {
			self::load() && GuardNgin_Redirect_Rest::routes();
		} ) );
		add_action( self::MOVE, GuardNgin_Quiet::hook( static function () {
			self::load() && GuardNgin_Redirect_Move::on();
		} ) );
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			add_action( 'init', GuardNgin_Quiet::hook( static function () {
				$is = self::state();
				if ( ( self::TABLES !== $is['v'] || ( $is['rough'] && $is['rough'] < time() - MINUTE_IN_SECONDS ) ) && self::load() ) {
					GuardNgin_Redirect_List::ready();
				}
				// lane 155: after new security keys no yes of a person fits any more. Everybody has to log in again then, so this comes at once.
				if ( self::TABLES === self::state()['v'] && self::state()['keys'] !== self::keys_mark() && self::load() ) {
					guardngin_load_checks();
					GuardNgin_Redirect_Care::new_keys();
				}
			} ) );
		}
	}

	/**
	 * Load everything about the list.
	 *
	 * @return bool Are the files there? In the middle of an update one can be missing, and PHP would stop at it.
	 */
	public static function load() {
		foreach ( array( 'tools', 'lock', /* lane missing */ 'own-visit', 'missing', 'redirect-list', 'redirect-test', 'redirect-slugs', 'redirect-move', 'redirect-out', 'redirect-care', 'redirect-rest' ) as $guardngin_name ) {
			if ( ! class_exists( 'GuardNgin_' . ucwords( str_replace( '-', '_', $guardngin_name ), '_' ), false ) ) {
				$file = __DIR__ . '/class-guardngin-' . $guardngin_name . '.php';
				if ( ! is_file( $file ) ) {
					return false;
				}
				require_once $file;
			}
		}
		return true;
	}

	/**
	 * What WordPress has loaded about the list.
	 *
	 * @return array
	 */
	public static function state() {
		$is = get_option( self::OPTION );
		return ( is_array( $is ) ? $is : array() ) + array( 'v' => 0, 'n' => 0, 'early' => array(), 'regex' => false, 'rough' => 0, 'seed' => '', 'since' => 0, /* lane 155 */ 'keys' => '' );
	}

	/**
	 * Name of a table. Asked every time: in a network the start of the name changes.
	 *
	 * @param string $what redirects or missed.
	 * @return string
	 */
	public static function table( $what = 'redirects' ) {
		global $wpdb;
		return $wpdb->prefix . 'guardngin_' . $what;
	}

	/**
	 * Is the Redirection plugin at work? It answers before GuardNgin. So long GuardNgin makes no redirects by itself, and counts nothing.
	 *
	 * @return bool
	 */
	public static function other() {
		return defined( 'REDIRECTION_VERSION' );
	}

	// ---------------------------------------------------------------- Addresses.

	/**
	 * A path as a person reads it: umlauts and Chinese letters instead of %C3%BC. What has a meaning in an address stays as it is, and so
	 * does everything that is no UTF-8.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function plain( $path ) {
		$out = preg_replace_callback(
			'~%([0-9a-f]{2})~i',
			static function ( $m ) {
				$c = chr( hexdec( $m[1] ) );
				return $c < ' ' || "\x7F" === $c || false !== strpos( '/?#%', $c ) ? strtoupper( $m[0] ) : $c;
			},
			(string) $path
		);
		if ( 1 !== preg_match( '~~u', $out ) ) {
			$out = preg_replace_callback(
				'~%[0-9a-f]{2}|[\x80-\xFF]~i',
				static function ( $m ) {
					return 1 === strlen( $m[0] ) ? rawurlencode( $m[0] ) : strtoupper( $m[0] );
				},
				(string) $path
			);
		} elseif ( class_exists( 'Normalizer', false ) && preg_match( '~[\x80-\xFF]~', $out ) ) {
			// A Mac writes "ü" as two letters.
			$one = Normalizer::normalize( $out, Normalizer::FORM_C );
			$out = is_string( $one ) ? $one : $out;
		}
		return $out;
	}

	/**
	 * The same path for the database and for the browser, only simple letters.
	 *
	 * @param string $path Path, from plain().
	 * @return string
	 */
	public static function coded( $path ) {
		return preg_replace_callback(
			'~%(?![0-9A-F]{2})|[^A-Za-z0-9/_.\~%:@!$&\'()*+,;=\[\]-]~',
			static function ( $m ) {
				return rawurlencode( $m[0] );
			},
			(string) $path
		);
	}

	/**
	 * Small letters. Not the plain function: its rule for a letter at the end of a Greek word came with PHP 8.3, and then no key would fit.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function small( $text ) {
		return function_exists( 'mb_convert_case' ) ? mb_convert_case( $text, MB_CASE_LOWER_SIMPLE, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Path and query of an address. The host is not looked at.
	 *
	 * @param string $url Address or path.
	 * @return array Path as in plain(), query as it is.
	 */
	public static function parts( $url ) {
		$url = preg_replace( '~^[a-z][a-z0-9+.-]*://[^/?#]*~i', '', substr( (string) $url, 0, 4 * self::LONG ) );
		$url = explode( '?', strtok( $url . '#', '#' ), 2 );
		$url = array( $url[0] ? $url[0] : '/', isset( $url[1] ) ? $url[1] : '' );
		return array( preg_replace( '~/{2,}~', '/', '/' . ltrim( self::plain( $url[0] ), '/' ) ), $url[1] );
	}

	/**
	 * The parts of a query, sorted, so that ?a=1&b=2 is the same as ?b=2&a=1.
	 *
	 * @param string $query Query.
	 * @param bool   $all   Also the parts that only say where the visitor came from.
	 * @param bool   $sort  False = in the order in which they were sent.
	 * @return array "name=value", without % signs.
	 */
	public static function query( $query, $all = true, $sort = true ) {
		$out  = array();
		$many = array();
		foreach ( explode( '&', (string) $query ) as $part ) {
			$part = explode( '=', $part, 2 );
			$name = urldecode( $part[0] );
			if ( '[]' === substr( $name, -2 ) ) {
				// a[]=x&a[]=y: here the order says something.
				$many[ $name ] = isset( $many[ $name ] ) ? $many[ $name ] + 1 : 0;
				$name          = substr( $name, 0, -1 ) . $many[ $name ] . ']';
			}
			if ( '' !== $name && ( $all || ! preg_match( self::TRACK, $name ) ) ) {
				$out[] = $name . '=' . ( isset( $part[1] ) ? urldecode( $part[1] ) : '' );
			}
		}
		$sort && sort( $out, SORT_STRING );
		return $out;
	}

	/**
	 * Some programs write a space in a path as "+". Redirection reads it like that too, in everything but a pattern.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function spaces( $path ) {
		return str_replace( '+', ' ', $path );
	}

	/**
	 * Key of an address for the index. It is loose: small letters, no slash at the end, + is a space.
	 *
	 * @param string $path  Path, from parts().
	 * @param array  $query From query(), empty = without.
	 * @param bool   $below Key for everything below this address.
	 * @return string
	 */
	public static function key( $path, $query = array(), $below = false ) {
		$path = self::spaces( rtrim( $path, '/' ) );
		// A query can be in another code than UTF-8. It counts as it is then.
		$text = $path . ( $query ? '?' . implode( '&', $query ) : '' ) . ( $below ? '/**' : '' );
		return substr( md5( 1 === preg_match( '~~u', $text ) ? self::small( $text ) : strtolower( $text ) ), 0, 20 );
	}

	/**
	 * All keys under which a redirect for this request can be.
	 *
	 * @param string $path  Path.
	 * @param string $query Query.
	 * @param bool   $regex Are there patterns?
	 * @return array
	 */
	public static function keys( $path, $query, $regex = false ) {
		$out = array( self::key( $path ) );
		if ( '' !== $query ) {
			$out[] = self::key( $path, self::query( $query ) );
			$out[] = self::key( $path, self::query( $query, false ) );
		}
		$at = '';
		foreach ( array_slice( explode( '/', trim( $path, '/' ) ), 0, 20 ) as $part ) {
			$at   .= '/' . $part;
			$out[] = self::key( $at, array(), true );
		}
		if ( $regex ) {
			$out[] = 'regex';
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Key under which a redirect is kept.
	 *
	 * @param object $row Redirect: old, kind, query.
	 * @return string
	 */
	public static function row_key( $row ) {
		if ( 'regex' === $row->kind ) {
			return 'regex';
		}
		list( $path, $query ) = self::parts( $row->old );
		$with                 = in_array( $row->query, array( 'any', 'drop' ), true ) ? array() : self::query( $query, 'track' !== $row->query );
		return 'one' === $row->kind ? self::key( $path, $with ) : self::key( $path, array(), true );
	}

	/**
	 * The pattern as PHP wants it. The same as Redirection makes of it, else an import would mean something else.
	 *
	 * @param object $row Redirect.
	 * @return string
	 */
	public static function pattern( $row ) {
		return '@' . str_replace( '@', '\\@', rawurldecode( $row->old ) ) . '@s' . ( $row->strict & 1 ? '' : 'i' );
	}

	/**
	 * Does this redirect fit this address? The key only says that it may.
	 *
	 * @param object $row   Redirect.
	 * @param string $path  Path of the request, from parts().
	 * @param string $query Query of the request.
	 * @return bool
	 */
	public static function fits( $row, $path, $query ) {
		if ( 'regex' === $row->kind ) {
			return @preg_match( self::pattern( $row ), self::open( $path, $query ) ) > 0; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a pattern that is no pattern fits nothing.
		}
		list( $old, $has ) = self::parts( $row->old );
		$old               = self::spaces( $old );
		$path              = self::spaces( $path );
		if ( ! ( $row->strict & 1 ) ) {
			$old  = self::small( $old );
			$path = self::small( $path );
		}
		if ( 'one' !== $row->kind ) {
			// Everything below it, and the address itself.
			$path = $row->strict & 2 ? $path : rtrim( $path, '/' ) . '/';
			$is   = 0 === strpos( $path, rtrim( $old, '/' ) . '/' );
		} else {
			$is = $row->strict & 2 ? $old === $path : rtrim( $old, '/' ) === rtrim( $path, '/' );
		}
		if ( ! $is ) {
			return false;
		}
		$has = self::query( $has, 'track' !== $row->query, 'order' !== $row->query );
		$is  = self::query( $query, 'track' !== $row->query, 'order' !== $row->query );
		$some  = in_array( $row->query, array( 'any', 'drop' ), true );
		$small = static function ( $part ) use ( $row ) {
			// Only some parts are asked for: their names never depend on small and large letters.
			$at = $row->strict & 1 ? strpos( $part, '=' ) : strlen( $part );
			return GuardNgin_Redirects::small( substr( $part, 0, $at ) ) . substr( $part, $at );
		};
		if ( $some || ! ( $row->strict & 1 ) ) {
			$has = array_map( $small, $has );
			$is  = array_map( $small, $is );
		}
		return $some ? ! array_diff( $has, $is ) : $has === $is;
	}

	/**
	 * The address as a pattern sees it: everything readable, only the query as it was sent when it is put into the new address.
	 *
	 * @param string $path  Path.
	 * @param string $query Query.
	 * @param bool   $raw   The query as it was sent.
	 * @return string
	 */
	private static function open( $path, $query, $raw = false ) {
		return rawurldecode( $path ) . ( '' === $query ? '' : '?' . ( $raw ? $query : rawurldecode( $query ) ) );
	}

	/**
	 * The new address for this request, complete.
	 *
	 * @param object $row   Redirect.
	 * @param string $path  Path of the request.
	 * @param string $query Query of the request.
	 * @return string Empty = there is none.
	 */
	public static function target( $row, $path, $query ) {
		$new = (string) $row->new;
		if ( 'regex' === $row->kind ) {
			$new = @preg_replace( self::pattern( $row ), $new, self::open( $path, $query, true ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( ! is_string( $new ) ) {
				return '';
			}
			$new = explode( '?', $new, 2 );
			$new = str_replace( ' ', '%20', $new[0] ) . ( isset( $new[1] ) ? '?' . str_replace( ' ', '+', $new[1] ) : '' );
			if ( '/' === substr( $row->new, 0, 1 ) ) {
				// "/$1" with "/another.example" in it would be an address of another website.
				$new = '/' . ltrim( preg_replace( '~[\x00-\x20\x7F]~', '', str_replace( '\\', '/', $new ) ), '/' );
			}
		} elseif ( 'rest' === $row->kind ) {
			$old  = rtrim( self::parts( $row->old )[0], '/' );
			// Small letters can be longer or shorter in some languages, so the folders are counted, not the letters.
			$rest = implode( '/', array_slice( explode( '/', $path ), count( explode( '/', $old ) ) ) );
			$new  = '' === $rest ? $new : rtrim( strtok( $new, '?#' ), '/' ) . '/' . self::coded( ltrim( str_replace( '\\', '%5C', $rest ), '/' ) );
		}
		if ( 'regex' !== $row->kind && '' !== $query && in_array( $row->query, array( 'any', 'track' ), true ) ) {
			$new = self::along( $new, $query, 'track' === $row->query );
		}
		return self::absolute( $new );
	}

	/**
	 * Put the query of the visitor behind the new address. What the new address has itself is not sent twice.
	 *
	 * @param string $new   New address.
	 * @param string $query Query of the request.
	 * @param bool   $track Only the parts that say where the visitor came from.
	 * @return string
	 */
	private static function along( $new, $query, $track ) {
		$name = static function ( $part ) {
			return urldecode( strtok( $part . '=', '=' ) );
		};
		$has  = array_map( $name, array_filter( explode( '&', (string) wp_parse_url( self::absolute( $new ), PHP_URL_QUERY ) ), 'strlen' ) );
		$more = array();
		foreach ( explode( '&', $query ) as $part ) {
			if ( '' !== $part && '=' !== $part[0] && ! in_array( $name( $part ), $has, true ) && ( ! $track || preg_match( self::TRACK, $name( $part ) ) ) ) {
				$more[] = $part;
			}
		}
		if ( ! $more ) {
			return $new;
		}
		$end = explode( '#', $new, 2 );
		return $end[0] . ( false === strpos( $end[0], '?' ) ? '?' : '&' ) . implode( '&', $more ) . ( isset( $end[1] ) ? '#' . $end[1] : '' );
	}

	/**
	 * Start of the addresses of this website: "https://example.com". Not home_url(): plugins for languages change that.
	 *
	 * @return string
	 */
	public static function origin() {
		return preg_match( '~^https?://[^/?#]+~i', (string) get_option( 'home' ), $m ) ? $m[0] : '';
	}

	/**
	 * Folder of this website: "/" or "/shop/".
	 *
	 * @return string
	 */
	public static function base() {
		return trailingslashit( self::parts( (string) get_option( 'home' ) )[0] );
	}

	/**
	 * A complete address.
	 *
	 * @param string $url Path of this website, or an address.
	 * @return string Empty when it is neither.
	 */
	public static function absolute( $url ) {
		if ( preg_match( '~^https?://[^/?#\\\\]~i', $url ) ) {
			return $url;
		}
		return '/' === substr( $url, 0, 1 ) ? self::origin() . '/' . ltrim( str_replace( '\\', '/', $url ), '/' ) : '';
	}

	/**
	 * Start of a complete address. Not parse_url(): on some servers that breaks Chinese letters.
	 *
	 * @param string $url Address.
	 * @return array http or https, host in small letters, port without the usual ones. Empty = this is no address for a browser, or it has a
	 *               name and a password in it.
	 */
	public static function host( $url ) {
		return preg_match( '~^(https?)://([^/?#\s\\@:<>"]+)(?::(\d{1,5}))?(?=[/?#]|$)~iD', (string) $url, $m ) ? array( strtolower( $m[1] ), strtolower( $m[2] ), isset( $m[3] ) && ! in_array( $m[3], array( '80', '443' ), true ) ? $m[3] : '' ) : array( '', '', '' );
	}

	/**
	 * Is this an address of this website? With or without www and https, in its own folder.
	 *
	 * @param string $url Complete address.
	 * @return bool
	 */
	public static function is_own( $url ) {
		$bare = static function ( $url ) {
			list( , $host, $port ) = self::host( $url );
			return preg_replace( '~^www\.~', '', $host ) . ( '' === $port ? '' : ':' . $port );
		};
		return '' !== $bare( $url ) && $bare( $url ) === $bare( self::origin() );
	}

	/**
	 * The one that counts, out of all that may fit: the exact address first, then the longest folder, then the patterns in their order.
	 *
	 * @param array  $rows  Redirects.
	 * @param string $path  Path of the request.
	 * @param string $query Query.
	 * @return object|null
	 */
	public static function pick( $rows, $path, $query ) {
		$sort = static function ( $row ) {
			// With its own query before the one for all queries. What came from Redirection keeps the order that it had there.
			$one = 'one' === $row->kind;
			return array( array_search( $one || 'regex' === $row->kind ? $row->kind : 'all', self::KINDS, true ), $one ? (int) $row->place : 0, 'regex' === $row->kind ? 0 : -strlen( $row->old ), (int) $row->place, (int) $row->id );
		};
		usort(
			$rows,
			static function ( $a, $b ) use ( $sort ) {
				return $sort( $a ) <=> $sort( $b );
			}
		);
		foreach ( $rows as $row ) {
			if ( self::fits( $row, $path, $query ) ) {
				return $row;
			}
		}
		return null;
	}

	// ---------------------------------------------------------------- The request.

	/**
	 * A redirect for this visitor?
	 */
	public static function go() {
		$is = self::state();
		if ( 'none' === self::$look ) {
			self::say_page();
			// WordPress guesses too, and then nobody knows if the page exists.
			remove_action( 'template_redirect', 'redirect_canonical' );
			remove_action( 'template_redirect', 'wp_old_slug_redirect' );
			return;
		}
		if ( ! $is['v'] || ( ! $is['n'] && ! $is['rough'] && ! self::$look ) || strlen( self::$asked ) > self::LONG ) {
			return;
		}
		list( $path, $query ) = self::parts( self::$asked );
		$gone                 = is_404() || self::is_hidden(); // lane sitemap-page
		$all                  = $is['rough'] || self::$look;
		$keys                 = self::keys( $path, $query, $is['regex'] || $all );
		if ( ! $gone && ! $all && true !== $is['early'] && ! array_intersect( $keys, (array) $is['early'] ) ) {
			return;
		}
		$rows = self::rows( $keys, 'only' === self::$look );
		if ( ! $gone ) {
			// WordPress has a page. Only a redirect that stands in front of it counts, or one of which nobody knows that yet.
			$rows = array_filter(
				$rows,
				static function ( $row ) {
					return $row->early;
				}
			);
		}
		$row = self::pick( $rows, $path, $query );
		if ( 'only' === self::$look ) {
			self::say_page( $row );
		}
		if ( $row ) {
			self::send( $row, $path, $query );
		}
	}

	/**
	 * lane sitemap-page. Who may edit a draft gets it at its address too, and a visitor gets "not found". A redirect counts for both, else the
	 * people of the website would see another website than their visitors. A preview stays a preview.
	 *
	 * @return bool
	 */
	private static function is_hidden() {
		$id = is_user_logged_in() && is_singular() && ! isset( $_GET['preview'] ) ? get_queried_object_id() : 0; // phpcs:ignore WordPress.Security.NonceVerification -- only looked at.
		return $id && in_array( get_post_status( $id ), array( 'draft', 'pending' ), true );
	}

	/**
	 * Get everything that may fit.
	 *
	 * @param array $keys  Keys.
	 * @param bool  $waits Also the ones that wait for the end of the move from Redirection.
	 * @return array Rows.
	 */
	public static function rows( $keys, $waits = false ) {
		global $wpdb;
		$table = self::table();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, old, new, kind, code, query, strict, early, place, okay FROM `$table` WHERE k IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ') AND active ' . ( $waits ? 'IN (1, 2)' : '= 1' ) . ' LIMIT 1000', ...$keys ) ); // phpcs:ignore WordPress.DB -- own table, one question.
	}

	/**
	 * Send the visitor to the new address.
	 *
	 * @param object $row   Redirect.
	 * @param string $path  Path of the request.
	 * @param string $query Query.
	 */
	private static function send( $row, $path, $query ) {
		$code = (int) $row->code;
		if ( ! $code ) {
			// "Leave this address alone": it keeps a pattern away, and WordPress does not guess another address.
			remove_action( 'template_redirect', 'redirect_canonical' );
			return;
		}
		$url = $code < 400 ? self::target( $row, $path, $query ) : '';
		if ( $code < 400 && ( '' === $url || self::parts( $url ) === array( $path, $query ) && self::is_own( $url ) || ( ! self::is_own( $url ) && ! self::is_confirmed( $row ) ) ) ) {
			// No address, the same address again, or another website that nobody has confirmed: the check says it.
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'redirect of GuardNgin' );
		self::$look || self::visit( (int) $row->id );
		if ( $code >= 400 ) {
			// "Gone for good". The page for "not found" comes with it.
			global $wp_query;
			$wp_query->set_404();
			status_header( $code );
			nocache_headers();
			remove_action( 'template_redirect', 'redirect_canonical' );
			remove_action( 'template_redirect', 'wp_old_slug_redirect' );
			return;
		}
		// A browser would keep a 301 for ever, and go in a circle after the address was changed back. And no cache in between keeps it.
		nocache_headers();
		if ( wp_redirect( $url, $code, 'GuardNgin' ) ) { // phpcs:ignore WordPress.Security.SafeRedirect -- tested before it was saved, and another website was confirmed.
			exit;
		}
	}

	/**
	 * A person has confirmed that this redirect goes to another website. It counts for these two addresses only: a new one that somebody
	 * writes into the database is not confirmed.
	 *
	 * @param object $row Redirect.
	 * @return string
	 */
	public static function seal( $row ) {
		return GuardNgin_Watch::seal( 'redirect|' . $row->old . '|' . $row->new );
	}

	/**
	 * lane 155. A mark of the security keys, to see that the website got new ones. It says nothing about them.
	 *
	 * @return string
	 */
	public static function keys_mark() {
		return GuardNgin_Watch::seal( 'redirects' );
	}

	/**
	 * lane 155. The seal as it was until 1.5.4. It had no secret, so whoever wrote a redirect into the database could write it too.
	 *
	 * @param object $row Redirect.
	 * @return string
	 */
	public static function seal_before( $row ) {
		return substr( md5( 'ok|' . $row->old . '|' . $row->new ), 0, 12 );
	}

	/**
	 * lane 155. Has a person confirmed this other website? The seal of before counts only until the first request after the update that
	 * is not one of a visitor, see GuardNgin_Redirect_List::seal_again(). So no redirect stops in between.
	 *
	 * @param object $row Redirect.
	 * @return bool
	 */
	public static function is_confirmed( $row ) {
		return self::seal( $row ) === $row->okay || ( self::seal_before( $row ) === $row->okay && version_compare( (string) get_option( GuardNgin_Schedule::VERSION, '0' ), '1.5.5', '<' ) );
	}

	/**
	 * Count a visit.
	 *
	 * @param int $id Redirect.
	 */
	private static function visit( $id ) {
		global $wpdb;
		if ( ! self::is_guard() ) {
			$table = self::table();
			$wpdb->query( $wpdb->prepare( "UPDATE `$table` SET visits = visits + 1, last = %s WHERE id = %d", gmdate( 'Y-m-d H:i:s' ), $id ) ); // phpcs:ignore WordPress.DB -- own table.
		}
	}

	/**
	 * Is this a request of our own? It is no visit, neither here nor at a redirect.
	 *
	 * @return bool Also when the file for this is missing: in the middle of an update nothing is counted.
	 */
	private static function is_guard() {
		if ( self::$look || ( ! class_exists( 'GuardNgin_Own_Visit', false ) && ! is_file( __DIR__ . '/class-guardngin-own-visit.php' ) ) ) {
			return true;
		}
		require_once __DIR__ . '/class-guardngin-own-visit.php';
		return GuardNgin_Own_Visit::is();
	}

	// ---------------------------------------------------------------- GuardNgin looks at its own website.

	/**
	 * Value of the header for a request to the own website. It counts for some minutes, and it only shows how the website answers.
	 *
	 * @param string $what none or only.
	 * @param int    $ago  Pieces of ten minutes ago.
	 * @return string
	 */
	public static function look( $what, $ago = 0 ) {
		$seed = self::state()['seed'];
		return $seed ? $what . ':' . substr( hash_hmac( 'sha256', $what . '|' . ( (int) ( time() / 600 ) - $ago ), $seed ), 0, 32 ) : '';
	}

	/**
	 * Does this request have that header?
	 *
	 * @return string none, only, or empty.
	 */
	private static function looks() {
		$is = isset( $_SERVER['HTTP_X_GUARDNGIN_LOOK'] ) && is_string( $_SERVER['HTTP_X_GUARDNGIN_LOOK'] ) ? $_SERVER['HTTP_X_GUARDNGIN_LOOK'] : ''; // phpcs:ignore WordPress.Security -- only compared.
		foreach ( '' === $is ? array() : array( 'none', 'only' ) as $what ) {
			foreach ( array( 0, 1 ) as $ago ) {
				$want = self::look( $what, $ago );
				if ( $want && hash_equals( $want, $is ) ) {
					return $what;
				}
			}
		}
		return '';
	}

	/**
	 * Say in a header if WordPress has a page for this address: no, yes, or same = yes, and the query changes nothing.
	 *
	 * @param object|null $row The redirect that was found.
	 */
	private static function say_page( $row = null ) {
		global $wp;
		if ( ! headers_sent() ) {
			$vars = isset( $wp->public_query_vars ) ? (array) $wp->public_query_vars : array();
			$mine = array();
			foreach ( self::query( self::parts( self::$asked )[1] ) as $part ) {
				$mine[] = preg_replace( '~\[.*~', '', strtok( $part, '=' ) );
			}
			header( self::ANSWER . ': ' . ( is_404() ? 'no' : ( $mine && ! array_intersect( $mine, $vars ) ? 'same' : 'yes' ) ) . ( $row ? ' ' . (int) $row->id : '' ) );
		}
	}

	// ---------------------------------------------------------------- Addresses that visitors do not find.

	/**
	 * Count an address that does not exist: the address without its query, and the day. Nothing about the visitor.
	 */
	public static function missed() {
		$is = self::state();
		if ( ! $is['v'] || ! is_404() || self::other() || 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || ! self::counts( self::$asked ) || self::is_guard() ) {
			return;
		}
		self::load() && self::seen( self::$asked );
	}

	/**
	 * Count this address. Of the page where the visitor came from only one thing is kept: was it another website? Then the address stands
	 * there in a link, or in a search. Of a robot or a program only that it was one.
	 *
	 * @param string $url Address.
	 */
	public static function seen( $url ) {
		$from = isset( $_SERVER['HTTP_REFERER'] ) ? $_SERVER['HTTP_REFERER'] : ''; // phpcs:ignore WordPress.Security -- only compared, never kept.
		$from = is_string( $from ) && preg_match( '~^https?://[^/?#\s]+\.~i', $from ) ? $from : '';
		$who  = self::who( isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '' ); // phpcs:ignore WordPress.Security -- only compared, never kept.
		$own  = '' !== $from && self::is_own( $from );
		$path = self::parts( $url )[0];
		if ( ! $who && $own && self::key( self::parts( $from )[0] ) === self::key( $path ) ) {
			$who = 'robot'; // It names the address itself as the page before. Robots do that, a browser does not.
		}
		GuardNgin_Redirect_Care::count( $path, ! $who && '' !== $from && ! $own, $who );
	}

	/**
	 * What does this program say about itself? Asked at this moment only, and kept nowhere.
	 *
	 * @param mixed $agent User agent.
	 * @return string robot, program, or empty = a browser.
	 */
	public static function who( $agent ) {
		if ( is_string( $agent ) && preg_match( '~' . self::ROBOT . '~', str_replace( 'cubot', '', strtolower( $agent ) ) ) ) {
			return 'robot';
		}
		return is_string( $agent ) && preg_match( '~' . self::BROWSER . '~i', $agent ) && ! preg_match( '~' . self::PROGRAM . '~i', $agent ) ? '' : 'program';
	}

	/**
	 * Did a program ask for this that looks for holes, or for files that any website may have?
	 *
	 * @param string $path Path, without its query.
	 * @return bool
	 */
	public static function is_scan( $path ) {
		// Only signs, such as /-/-/-/.
		return ( strlen( $path ) > 1 && ! preg_match( '~[a-z0-9\x80-\xff]~i', rawurldecode( $path ) ) ) || 1 === preg_match( self::SCAN, $path );
	}

	/**
	 * Is this only the name of a folder that robots try?
	 *
	 * @param string $path Path, without its query.
	 * @return bool
	 */
	public static function is_guess( $path ) {
		return 1 === preg_match( self::GUESS, $path );
	}

	/**
	 * Can there be a key in this path, such as the one of a link for a new password? It is a long word of mixed letters and numbers. An
	 * address like that is never kept.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function is_secret( $path ) {
		foreach ( explode( '/', $path ) as $part ) {
			if ( preg_match( '~[0-9a-f]{24}|[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}~i', $part ) ) {
				return true;
			}
			$all = preg_match( '~[a-z]~', $part ) && preg_match( '~[A-Z]~', $part ) && preg_match( '~\d~', $part );
			$n   = 0;
			foreach ( preg_split( '~[^A-Za-z0-9]+~', $part, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
				$both  = preg_match( '~[a-z]~', $word ) && preg_match( '~[A-Z]~', $word );
				$long  = strlen( $word );
				$turns = preg_match_all( '~\d(?=[a-z])|[a-z](?=\d)~i', $word );
				if ( ( $long > 9 && $both && $turns ) || ( $long > 11 && $turns > 3 ) || ( $long > 19 && $both ) ) {
					return true;
				}
				$n += preg_match( '~[a-z][A-Z]|\d[A-Za-z]|[A-Za-z]\d~', $word );
			}
			// - and _ can be letters of a key too.
			if ( $all && $n > 1 && strlen( preg_replace( '~[^A-Za-z0-9]~', '', $part ) ) > 15 && ! preg_match( '~[-_][a-z]{4,}([-_]|$)|(^|[-_])[A-Z][a-z]{3,}([-_]|$)~', $part ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is this an address that a visitor may have looked for, and that may be kept? Not a scan, not one with an email address in it.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function counts( $url ) {
		$path = self::parts( $url )[0];
		if ( strlen( $path ) > 300 || preg_match( '~@|%[0-9A-F]{2}|[\x00-\x1F]|^/$~', $path ) || self::is_scan( $path ) || self::is_secret( $path ) ) {
			return false;
		}
		return ! preg_match( '~\.(css|txt|xml|woff2?|ttf|ico|webmanifest)$|^(/[^/]+)?/wp-content/(?!uploads/)|/(feed|embed|trackback|amp)/?$|[<>"{}|\\\\^`]~i', $path );
	}
}
