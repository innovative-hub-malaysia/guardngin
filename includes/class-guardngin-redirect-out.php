<?php
/**
 * Redirects as text: lines or a table that somebody brings in, and the whole list for the day a client leaves.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Redirect_Out
 */
class GuardNgin_Redirect_Out {

	/** So many lines can come in at once. */
	const LINES = 5000;

	/** Columns of the own table as CSV, and the names that other tools use. */
	const COLUMNS = array(
		'old'    => array( 'old', 'old address', 'source', 'source url', 'from', 'origin', 'redirect from', 'url' ),
		'new'    => array( 'new', 'new address', 'target', 'target url', 'to', 'destination', 'redirect to' ),
		'code'   => array( 'code', 'type', 'status code', 'redirect type', 'http code' ),
		'kind'   => array( 'kind' ),
		'active' => array( 'on', 'active', 'status', 'enabled' ),
		'note'   => array( 'note', 'title', 'comment' ),
	);

	// ---------------------------------------------------------------- In.

	/**
	 * Read lines: "/old /new", with a comma, a semicolon, a tab or an arrow between them. Or a CSV file with names in its first line.
	 *
	 * @param string $text Text.
	 * @return array List of old, new and so on. "bad" = this line is not readable.
	 */
	public static function lines( $text ) {
		$text = (string) $text;
		if ( 0 === strpos( $text, "\xEF\xBB\xBF" ) ) {
			$text = substr( $text, 3 );
		} elseif ( "\xFF\xFE" === substr( $text, 0, 2 ) && function_exists( 'mb_convert_encoding' ) ) {
			// "Unicode text" of Excel.
			$text = mb_convert_encoding( substr( $text, 2 ), 'UTF-8', 'UTF-16LE' );
		} elseif ( 1 !== preg_match( '~~u', $text ) && function_exists( 'mb_convert_encoding' ) ) {
			$text = mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
		}
		$rows = preg_split( '~\r\n|\r|\n~', trim( $text ) );
		$out  = array();
		$sign = '';
		$name = array();
		foreach ( array_slice( $rows, 0, self::LINES + 1 ) as $n => $line ) {
			if ( '' === trim( $line ) || '#' === substr( ltrim( $line ), 0, 1 ) ) {
				continue;
			}
			if ( ! $n ) {
				foreach ( array( ',', ';', "\t" ) as $try ) {
					$head = self::names( str_getcsv( $line, $try, '"', '\\' ) );
					if ( isset( $head['old'], $head['new'] ) ) {
						$sign = $try;
						$name = $head;
					}
				}
				if ( $name ) {
					continue;
				}
			}
			if ( $name ) {
				$cell = str_getcsv( $line, $sign, '"', '\\' );
				$one  = array();
				foreach ( $name as $key => $at ) {
					// A table program must not take a cell for a formula, so there is a sign before it.
					$one[ $key ] = isset( $cell[ $at ] ) ? preg_replace( "~^'(?=[=+@-])~", '', trim( $cell[ $at ] ) ) : '';
				}
				$one['code']   = isset( $one['code'] ) && ctype_digit( $one['code'] ) ? (int) $one['code'] : 301;
				$one['active'] = ! isset( $one['active'] ) || ! in_array( strtolower( $one['active'] ), array( '0', 'no', 'off', 'disabled', 'false' ), true );
				if ( isset( $one['kind'] ) && '' === $one['kind'] ) {
					unset( $one['kind'] );
				}
				$out[] = $one;
				continue;
			}
			$out[] = self::line( trim( $line ) );
		}
		return array_slice( $out, 0, self::LINES );
	}

	/**
	 * Which column is what?
	 *
	 * @param array $cells First line.
	 * @return array Name => place.
	 */
	private static function names( $cells ) {
		$out = array();
		foreach ( $cells as $at => $cell ) {
			foreach ( self::COLUMNS as $key => $words ) {
				if ( ! isset( $out[ $key ] ) && in_array( strtolower( trim( (string) $cell ) ), $words, true ) ) {
					$out[ $key ] = $at;
				}
			}
		}
		return $out;
	}

	/**
	 * One line without names.
	 *
	 * @param string $line Line.
	 * @return array
	 */
	private static function line( $line ) {
		$part = preg_split( '~\s*(?:->|=>|→|\t|;)\s*|\s*,\s*(?=["\']?(?:(?:https?:/)?/|\d{3}["\']?\s*$))|\s+(?=(?:https?:/)?/)|\s+(?=\d{3}\s*$)~u', $line );
		$part = array_map(
			static function ( $cell ) {
				return trim( $cell, " \t\"'" );
			},
			is_array( $part ) ? array_values( array_filter( $part, 'strlen' ) ) : array()
		);
		$code = count( $part ) > 2 && preg_match( '~^\d{3}$~', end( $part ) ) ? (int) array_pop( $part ) : 301;
		return 2 === count( $part ) ? array( 'old' => $part[0], 'new' => $part[1], 'code' => $code ) : array( 'old' => $line, 'new' => '', 'bad' => true );
	}

	// ---------------------------------------------------------------- Out.

	/**
	 * Every redirect of the list, in pieces.
	 *
	 * @param callable $each Gets a row.
	 * @throws RuntimeException When the database gives no answer: half a list would look like the whole one.
	 */
	private static function each( $each ) {
		global $wpdb;
		$table = GuardNgin_Redirects::table();
		$last  = 0;
		do {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE id > %d AND active < 2 ORDER BY id LIMIT 500", $last ) ); // phpcs:ignore WordPress.DB
			if ( ! empty( $wpdb->last_error ) ) {
				throw new RuntimeException( 'No answer of the database.' );
			}
			foreach ( $rows as $row ) {
				$last = (int) $row->id;
				$each( $row );
			}
		} while ( 500 === count( $rows ) );
	}

	/**
	 * The list as CSV. It can come in again.
	 *
	 * @return string
	 */
	public static function csv() {
		$out  = "old,new,code,kind,on,visits,last visit,note\n";
		$cell = static function ( $text ) {
			$text = (string) $text;
			$text = preg_match( '~^[=+@-]~', $text ) ? "'" . $text : $text;
			return preg_match( '~[",;\n\r\t]~', $text ) ? '"' . str_replace( '"', '""', $text ) . '"' : $text;
		};
		self::each(
			static function ( $row ) use ( &$out, $cell ) {
				$last = $row->last && $row->last > '1971' ? substr( $row->last, 0, 10 ) : '';
				$out .= implode( ',', array_map( $cell, array( $row->old, $row->new, $row->code, $row->kind, $row->active ? 'yes' : 'no', $row->visits, $last, $row->note ) ) ) . "\n";
			}
		);
		return $out;
	}

	/**
	 * A path as a part of a pattern. + is a space, see GuardNgin_Redirects::spaces().
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function path( $path ) {
		return preg_replace( '~\\\\\+| ~', '[ +]', preg_quote( $path ) );
	}

	/**
	 * A redirect as a pattern for the path without its first slash, as Apache sees it: every % is read already.
	 *
	 * @param object $row  Redirect.
	 * @param string $path Its path inside of the website.
	 * @return string
	 */
	private static function apache( $row, $path ) {
		$end   = '/' === substr( $path, -1 ) ? '/' : '';
		$path  = self::path( rawurldecode( trim( $path, '/' ) ) );
		$slash = $row->strict & 2;
		if ( 'one' === $row->kind ) {
			return '^' . $path . ( $slash ? $end : '/?' ) . '$';
		}
		return '^' . $path . ( 'all' === $row->kind ? ( $slash ? '/' : '(?:/|$)' ) : ( $slash ? '/(.*)$' : '(?:/(.*))?$' ) );
	}

	/**
	 * "Everything below it" as a pattern for Redirection, which sees the query behind the path.
	 *
	 * @param object $row Redirect.
	 * @return array Pattern, new address.
	 */
	private static function pattern( $row ) {
		$path  = '^' . self::path( rtrim( GuardNgin_Redirects::parts( $row->old )[0], '/' ) );
		$slash = $row->strict & 2 ? '' : '?';
		$along = 'any' === $row->query && false === strpos( $row->new, '?' );
		if ( 'all' === $row->kind ) {
			return array( $path . '(?:/[^?]*)' . $slash . '(\?.*)?$', $row->new . ( $along ? '$1' : '' ) );
		}
		return array( $path . '(?:/([^?]*))' . $slash . '(\?.*)?$', rtrim( $row->new, '/' ) . '/$1' . ( $along ? '$2' : '' ) );
	}

	/**
	 * The list as lines for the file .htaccess of an Apache or LiteSpeed server.
	 *
	 * @return string
	 */
	public static function htaccess() {
		$base  = GuardNgin_Redirects::base();
		$out   = "# Redirects from GuardNgin. Put these lines at the top of the file .htaccess in the folder of the website,\n# above \"# BEGIN WordPress\". Test the website right after that: a mistake in this file stops the whole website.\n<IfModule mod_rewrite.c>\nRewriteEngine On\n";
		$left  = array();
		$page  = array();
		$rows  = array( 'one' => array(), 'all' => array(), 'regex' => array() );
		self::each(
			static function ( $row ) use ( &$rows ) {
				if ( $row->active ) {
					$rows[ 'rest' === $row->kind ? 'all' : $row->kind ][] = $row;
				}
			}
		);
		// The exact addresses first, then the longest folders: the same order as in GuardNgin_Redirects::pick().
		foreach ( array( 'one', 'all' ) as $kind ) {
			usort(
				$rows[ $kind ],
				static function ( $a, $b ) use ( $kind ) {
					return array( 'one' === $kind ? (int) $a->place : 0, -strlen( $a->old ), (int) $a->place, (int) $a->id ) <=> array( 'one' === $kind ? (int) $b->place : 0, -strlen( $b->old ), (int) $b->place, (int) $b->id );
				}
			);
		}
		foreach ( array_merge( $rows['one'], $rows['all'], $rows['regex'] ) as $row ) {
			if ( 'regex' === $row->kind ) {
				$left[] = $row->old . ' to ' . $row->new;
				continue;
			}
			if ( self::behind( $row ) ) {
				$page[] = $row->old . ' to ' . $row->new;
				continue;
			}
			list( $path, $query ) = GuardNgin_Redirects::parts( $row->old );
			$what                 = self::quoted( self::apache( $row, substr( $path, strlen( $base ) ) ) );
			$flag                 = $row->strict & 1 ? '' : 'NC,';
			foreach ( self::asked( $row, $query ) as $pattern ) {
				$out .= 'RewriteCond %{QUERY_STRING} "' . $pattern . '"' . ( $flag ? ' [NC]' : '' ) . "\n";
			}
			if ( ! $row->early && 'one' !== $row->kind ) {
				// Files that exist stay. Pages of WordPress cannot be seen here.
				$out .= "RewriteCond %{REQUEST_FILENAME} !-f\n";
			}
			if ( $row->code >= 400 || ! $row->code ) {
				$out .= 'RewriteRule "' . $what . '" - [' . $flag . ( $row->code ? 'R=' . (int) $row->code : 'END' ) . ( $row->code ? ',L' : '' ) . "]\n";
				continue;
			}
			// % and $ have a meaning in a new address, and "NE" keeps what is written with % already.
			$to   = 'rest' === $row->kind ? self::target( rtrim( $row->new, '/' ) . '/' ) . '$1' : self::target( $row->new );
			$has  = false !== strpos( $to, '?' );
			$drop = 'any' === $row->query ? ( $has ? 'QSA,' : '' ) : ( $has ? '' : 'QSD,' );
			$out .= 'RewriteRule "' . $what . '" "' . $to . '" [' . $flag . $drop . 'NE,R=' . (int) $row->code . ",L]\n";
		}
		$out .= "</IfModule>\n";
		foreach ( array( 'they are patterns from the plugin Redirection' => $left, 'a page has the old address now, and it would not open any more' => $page ) as $why => $list ) {
			$out .= $list ? '# Not in these lines, because ' . $why . ":\n# " . implode( "\n# ", preg_replace( '~[\r\n]~', ' ', $list ) ) . "\n" : '';
		}
		return $out;
	}

	/**
	 * Does a page have the old address of this redirect? In GuardNgin the page wins then. Elsewhere the redirect would hide it.
	 *
	 * @param object $row Redirect.
	 * @return bool
	 */
	private static function behind( $row ) {
		if ( $row->early || 'one' !== $row->kind ) {
			return false;
		}
		$g    = 'GuardNgin_Redirects';
		$path = $g::parts( $row->old )[0];
		foreach ( GuardNgin_Redirect_Care::named( strtolower( $g::coded( basename( $path ) ) ) ) as $url ) {
			if ( $g::key( $g::parts( $url )[0] ) === $g::key( $path ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What the query of a request must look like, as patterns for Apache, which sees it with every % sign.
	 *
	 * @param object $row   Redirect.
	 * @param string $query Query of its old address.
	 * @return array Patterns. All of them have to fit.
	 */
	public static function asked( $row, $query ) {
		$parts = array_map( array( __CLASS__, 'signs' ), array_values( array_filter( explode( '&', $query ), 'strlen' ) ) );
		if ( 'order' === $row->query || ( 'exact' === $row->query && count( $parts ) < 2 ) ) {
			return array( '^' . implode( '&', $parts ) . '$' );
		}
		$out = array();
		foreach ( $parts as $part ) {
			$out[] = '(^|&)' . $part . '(&|$)';
		}
		if ( 'exact' === $row->query ) {
			$out[] = '^[^&]*(&[^&]*){' . ( count( $parts ) - 1 ) . '}$';
		} elseif ( 'track' === $row->query ) {
			// Only what says where the visitor came from may be there too.
			$out[] = '^((' . implode( '|', array_merge( $parts, array( substr( GuardNgin_Redirects::TRACK, 2, -3 ) . '(=[^&]*)?' ) ) ) . ')(&|$))*$';
		}
		return $out;
	}

	/**
	 * One part of a query as a pattern: a sign can be there as it is, or with its number.
	 *
	 * @param string $part Such as id=5.
	 * @return string
	 */
	private static function signs( $part ) {
		$part = array_map(
			static function ( $text ) {
				return preg_replace_callback(
					'~[^A-Za-z0-9_-]~',
					static function ( $m ) {
						$code = '%' . preg_replace_callback(
							'~[A-F]~',
							static function ( $letter ) {
								return '[' . $letter[0] . strtolower( $letter[0] ) . ']';
							},
							strtoupper( bin2hex( $m[0] ) )
						);
						if ( ' ' === $m[0] ) {
							return '(\\+|' . $code . ')';
						}
						return preg_match( '~[!-\~]~', $m[0] ) && false === strpos( '&#%+"\\', $m[0] ) ? '(' . preg_quote( $m[0] ) . '|' . $code . ')' : $code;
					},
					urldecode( $text )
				);
			},
			explode( '=', $part, 2 )
		);
		return $part[0] . ( isset( $part[1] ) && '' !== $part[1] ? '=' . $part[1] : '=?' );
	}

	/**
	 * A piece between quotes.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function quoted( $text ) {
		return str_replace( '"', '\"', $text );
	}

	/**
	 * A new address for Apache: % and $ stand for themselves.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function target( $url ) {
		return self::quoted( preg_replace( '~([%$])~', '\\\\$1', GuardNgin_Redirects::absolute( $url ) ) );
	}

	/**
	 * The list in the format of the plugin Redirection, which can bring it in with "Import".
	 *
	 * @return string JSON.
	 */
	public static function redirection() {
		$groups = array( 'GuardNgin' => 1 );
		$list   = array();
		$flags  = array( 'exact' => 'exact', 'order' => 'exactorder', 'drop' => 'ignore', 'any' => 'pass', 'track' => 'exact' );
		self::each(
			static function ( $row ) use ( &$groups, &$list, $flags ) {
				$group = '' === $row->part ? 'GuardNgin' : $row->part;
				if ( ! isset( $groups[ $group ] ) ) {
					$groups[ $group ] = count( $groups ) + 1;
				}
				$url   = $row->old;
				$new   = $row->new;
				$regex = 'one' !== $row->kind;
				if ( $regex && 'regex' !== $row->kind ) {
					list( $url, $new ) = self::pattern( $row );
				}
				// "Only when no page is found" is a kind of its own there.
				$behind = self::behind( $row );
				$list[] = array(
					'url'         => $url,
					'match_type'  => $behind ? 'page' : 'url',
					'match_data'  => array( 'source' => array( 'flag_query' => $regex ? 'exact' : $flags[ $row->query ], 'flag_case' => ! ( $row->strict & 1 ), 'flag_trailing' => ! $regex && ! ( $row->strict & 2 ), 'flag_regex' => $regex ) ),
					'action_code' => (int) $row->code,
					'action_type' => $row->code ? ( $row->code >= 400 ? 'error' : 'url' ) : 'nothing',
					'action_data' => ( $behind ? array( 'page' => '404' ) : array() ) + array( 'url' => $new ),
					'title'       => $row->note,
					'regex'       => $regex,
					// Redirection takes the first one that fits, so this is the same order as in GuardNgin_Redirects::pick().
					'position'    => 'one' === $row->kind ? ( $row->place ? 3000 + (int) $row->place : max( 0, 3000 - strlen( $row->old ) ) ) : ( 'regex' === $row->kind ? 2000000 + (int) $row->place : 1000000 - strlen( $row->old ) ),
					'group_id'    => $groups[ $group ],
					'enabled'     => (bool) $row->active,
					'status'      => $row->active ? 'enabled' : 'disabled',
				);
			}
		);
		$out = array();
		foreach ( $groups as $name => $id ) {
			$out[] = array( 'id' => $id, 'name' => (string) $name, 'module_id' => 1, 'enabled' => true, 'status' => 'enabled' );
		}
		return wp_json_encode( array( 'plugin' => array( 'version' => 'GuardNgin ' . GUARDNGIN_VERSION, 'date' => gmdate( 'r' ) ), 'groups' => $out, 'redirects' => $list ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
	}
}
