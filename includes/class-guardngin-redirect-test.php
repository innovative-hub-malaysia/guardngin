<?php
/**
 * Tests a redirect from outside, before it is saved and after it. By hand, from a file, from an SEO tool: always the same tests, and every
 * one has a clear answer.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Redirect_Test
 */
class GuardNgin_Redirect_Test {

	/** So many requests at the same time while a person waits. A small server has only a few places, and one of them is this request itself. */
	const LINES = 3;

	/** Seconds for one answer, and steps from one address to the next. */
	const WAIT = 8;
	const HOPS = 5;

	/** What a person can say yes to: another website, and an address that gave no clear answer. */
	const ASK = array( 'other', 'unsure' );

	/** Answers of this request: the same address is asked only once. @var array */
	private static $known = array();

	/** Forget the answers. */
	public static function fresh() {
		self::$known = array();
	}

	/**
	 * Save redirects after their tests.
	 *
	 * @param array $list  List of what a person or a tool has sent, see GuardNgin_Redirect_List::clean().
	 * @param array $yes   What was confirmed, see ASK.
	 * @param int   $until Stop at this time. 0 = no limit.
	 * @param bool  $save  Save it, or only test it.
	 * @return array For every one: ok, code, message, id, old, new. "later" = there was no time, nothing was done with it.
	 */
	public static function add( $list, $yes = array(), $until = 0, $save = true ) {
		$out  = array();
		$list = self::inside( $list );
		foreach ( array_chunk( $list, self::lines(), true ) as $part ) {
			if ( $until && time() >= $until ) {
				foreach ( $part as $n => $in ) {
					$out[ $n ] = self::say( false, 'later', 'There was no time left for this one. Send it again.' );
				}
				continue;
			}
			$rows = array();
			foreach ( $part as $n => $in ) {
				$rows[ $n ] = GuardNgin_Redirect_List::clean( $in );
			}
			self::ahead( array_filter( $rows, 'is_object' ) );
			$new = array();
			foreach ( $rows as $n => $row ) {
				$out[ $n ] = is_object( $row ) ? self::look( $row, $yes ) : self::say( false, $row[0], $row[1] );
				if ( $out[ $n ]['ok'] && $save && 'same' !== $out[ $n ]['code'] ) {
					$id = GuardNgin_Redirect_List::insert( $row );
					if ( ! $id ) {
						// The line above can have made the same one.
						$twin      = GuardNgin_Redirect_List::same_old( $row );
						$out[ $n ] = $twin ? self::twin( $row, $twin ) : self::say( false, 'database', 'The database did not take it.' );
						continue;
					}
					$out[ $n ]['id'] = $id;
					$new[ $n ]       = $row;
				}
				if ( ! $save && $out[ $n ]['ok'] && 'same' !== $out[ $n ]['code'] ) {
					$out[ $n ] = self::say( true, 'good', 'The tests are good. Nothing is saved yet.' );
				}
				if ( is_object( $row ) ) {
					$out[ $n ] += array( 'old' => $row->old, 'new' => $row->new );
				}
			}
			foreach ( self::prove( $new ) as $n => $text ) {
				$out[ $n ]['message'] = $text ? $text : $out[ $n ]['message'];
				$out[ $n ]['code']    = $text ? 'hidden' : $out[ $n ]['code'];
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * A list can have a chain in itself: /a to /b, and /b to /c. The first one is made /a to /c, else its new address would be "not found".
	 *
	 * @param array $list List of old, new and so on.
	 * @return array The same list.
	 */
	public static function inside( $list ) {
		$g   = 'GuardNgin_Redirects';
		$key = static function ( $url ) use ( $g ) {
			return is_scalar( $url ) && '' !== trim( (string) $url ) && $g::is_own( $g::absolute( preg_match( '~^https?://~i', trim( $url ) ) ? trim( $url ) : '/' . ltrim( trim( $url ), '/' ) ) ) ? $g::key( $g::parts( trim( $url ) )[0], $g::query( $g::parts( trim( $url ) )[1] ) ) : '';
		};
		$to  = array();
		foreach ( $list as $in ) {
			if ( is_array( $in ) && isset( $in['old'], $in['new'] ) && ( empty( $in['kind'] ) || 'one' === $in['kind'] ) && '' !== $key( $in['old'] ) ) {
				$to[ $key( $in['old'] ) ] = $in['new'];
			}
		}
		foreach ( $list as $n => $in ) {
			$seen = is_array( $in ) && isset( $in['old'], $in['new'] ) ? array( $key( $in['old'] ) ) : array( '' );
			$at   = $seen[0] ? $key( $in['new'] ) : '';
			while ( '' !== $at && isset( $to[ $at ] ) && ! in_array( $at, $seen, true ) ) {
				$seen[]            = $at;
				$list[ $n ]['new'] = $to[ $at ];
				$at                = $key( $to[ $at ] );
			}
			if ( '' !== $at && $at === $seen[0] ) {
				$list[ $n ]['new'] = $in['new']; // A circle: its own test says so.
			}
		}
		return $list;
	}

	/**
	 * Change a redirect after the same tests.
	 *
	 * @param int   $id  Id.
	 * @param array $in  Only what is new.
	 * @param array $yes What was confirmed.
	 * @return array ok, code, message.
	 */
	public static function change( $id, $in, $yes = array() ) {
		$was = GuardNgin_Redirect_List::get( $id );
		if ( ! $was ) {
			return self::say( false, 'missing', 'This redirect does not exist any more.' );
		}
		$in   = array_intersect_key( (array) $in, array_flip( array( 'old', 'new', 'kind', 'code', 'note', 'active' ) ) );
		$move = array_filter(
			array( 'old', 'new', 'kind', 'code' ),
			static function ( $name ) use ( $in, $was ) {
				return isset( $in[ $name ] ) && (string) $in[ $name ] !== (string) $was->$name;
			}
		);
		$on   = ! $was->active && ! empty( $in['active'] );
		if ( ! $move && ! $on ) {
			$new = array();
			if ( isset( $in['note'] ) ) {
				$new['note'] = GuardNgin_Redirect_List::words( $in['note'], 190 );
			}
			if ( isset( $in['active'] ) ) {
				$new['active'] = $in['active'] ? 1 : 0;
			}
			$new && GuardNgin_Redirect_List::set( array( $id ), $new );
			$was->active && isset( $new['active'] ) && ! $new['active'] && self::told( 'off', array( $was ) );
			return self::say( true, 'saved', isset( $new['active'] ) && ! $new['active'] ? 'It is off now.' : 'Saved.' ) + array( 'id' => (int) $id );
		}
		if ( 'regex' === $was->kind || ! in_array( (int) $was->code, GuardNgin_Redirect_List::CODES, true ) ) {
			if ( $move ) {
				return self::say( false, 'kind', 'This one came from the Redirection plugin and cannot be changed here. Make a new one, and delete this one.' );
			}
			GuardNgin_Redirect_List::set( array( $id ), array( 'active' => 1 ) );
			self::told( 'on', array( $was ) );
			return self::say( true, 'saved', 'It is on again.' ) + array( 'id' => (int) $id );
		}
		$row = GuardNgin_Redirect_List::clean( $in + array( 'old' => $was->old, 'new' => $was->new, 'kind' => $was->kind, 'code' => $was->code, 'note' => $was->note, 'active' => 1, 'made' => 'hand', 'part' => $was->part ) );
		if ( ! is_object( $row ) ) {
			return self::say( false, $row[0], $row[1] );
		}
		if ( $row->old === $was->old && $row->kind === $was->kind ) {
			// It keeps what it had from Redirection, and so it may stand in front of a page too.
			foreach ( array( 'query', 'strict', 'early', 'place' ) as $name ) {
				$row->$name = $was->$name;
			}
		}
		if ( $row->new === $was->new ) {
			$row->okay = $was->okay;
		}
		$row->visits = $was->visits;
		$row->last   = $was->last;
		self::fresh();
		$r = self::look( $row, $yes, $was );
		if ( ! $r['ok'] ) {
			return $r;
		}
		if ( ! GuardNgin_Redirect_List::update( $id, $row ) ) {
			return self::say( false, 'database', 'The database did not take it.' );
		}
		GuardNgin_Redirect_List::forget( array( $was->old ) );
		$move ? self::told( 'changed', array( $row ), $was ) : self::told( 'on', array( $row ) );
		$text = self::prove( array( $row ) )[0];
		return array( 'ok' => true, 'code' => $text ? 'hidden' : 'saved', 'message' => $text ? $text : $r['message'], 'id' => (int) $id, 'old' => $row->old, 'new' => $row->new );
	}

	/**
	 * Delete redirects because a person wants it, and write it down.
	 *
	 * @param array $ids Ids.
	 * @return int How many.
	 */
	public static function remove( $ids ) {
		$rows = array_values( array_filter( array_map( array( 'GuardNgin_Redirect_List', 'get' ), array_unique( array_map( 'intval', (array) $ids ) ) ) ) );
		$n    = GuardNgin_Redirect_List::remove( $ids );
		$n && $rows && self::told( 'gone', $rows );
		return $n;
	}

	/**
	 * A line for History: who did it stands in every event. Many that are deleted at once are one line.
	 *
	 * @param string      $what gone, off, on or changed.
	 * @param array       $rows Redirects as they are now, or as they were when they are gone.
	 * @param object|null $was  Before the change.
	 */
	private static function told( $what, $rows, $was = null ) {
		$words = array( 'gone' => 'deleted', 'off' => 'switched off', 'on' => 'switched on', 'changed' => 'changed' );
		$pair  = static function ( $row ) {
			return array( 'from' => self::read( $row->old ), 'to' => self::read( $row->new ) );
		};
		$data  = $pair( $rows[0] );
		if ( 1 < count( $rows ) ) {
			$list = array_map( static function ( $row ) use ( $pair ) {
				return implode( ' > ', $pair( $row ) );
			}, array_slice( $rows, 0, 8 ) );
			$data = array( 'what' => array_merge( $list, count( $rows ) > 8 ? array( 'and ' . ( count( $rows ) - 8 ) . ' more' ) : array() ) );
		} elseif ( $was && $pair( $was ) !== $data ) {
			$data['what'] = 'before: ' . implode( ' > ', $pair( $was ) );
		}
		GuardNgin_Events::add( 'guard', 'redirect-' . $what, 'info', ( 1 < count( $rows ) ? 'Redirects were ' . $words[ $what ] . ': ' . count( $rows ) : 'A redirect was ' . $words[ $what ] ), $data );
	}

	/**
	 * An answer.
	 *
	 * @param bool   $ok      Can it be saved, or is it?
	 * @param string $code    Short name, for tools.
	 * @param string $message Sentence.
	 * @return array
	 */
	private static function say( $ok, $code, $message ) {
		return compact( 'ok', 'code', 'message' );
	}

	/**
	 * There is one for this address already.
	 *
	 * @param object $row  New one.
	 * @param object $twin The one of before.
	 * @return array
	 */
	private static function twin( $row, $twin ) {
		$same = $twin->new === $row->new && $twin->kind === $row->kind && $twin->active;
		return ( $same ? self::say( true, 'same', 'This redirect is in the list already.' ) : self::say( false, 'double', 'There is a redirect for this address already' . ( $twin->active ? '' : ', it is off' ) . '. It leads to ' . self::read( $twin->new ) . '. Change that one.' ) ) + array( 'id' => (int) $twin->id );
	}

	/**
	 * Ask the website everything that look() needs, some at the same time.
	 *
	 * @param array $rows Redirects.
	 */
	private static function ahead( $rows ) {
		$ask = array();
		foreach ( $rows as $row ) {
			$ask[] = array( GuardNgin_Redirects::absolute( $row->old ), 'none' );
			if ( '/' === $row->new[0] || $row->okay ) {
				$ask[] = array( GuardNgin_Redirects::absolute( $row->new ), '' );
			}
		}
		self::ask( $ask );
	}

	/**
	 * Test one redirect. Changes its new address when that goes on to another one.
	 *
	 * @param object      $row Redirect.
	 * @param array       $yes What was confirmed.
	 * @param object|null $was The same redirect before a change.
	 * @return array ok, code, message.
	 */
	public static function look( $row, $yes = array(), $was = null ) {
		$g    = 'GuardNgin_Redirects';
		$twin = GuardNgin_Redirect_List::same_old( $row, $was ? (int) $was->id : 0 );
		if ( $twin ) {
			return self::twin( $row, $twin );
		}
		$more = '';
		// The new address first. When it goes on, the last address is saved.
		$own = $g::is_own( $g::absolute( $row->new ) );
		if ( ! $own && $g::seal( $row ) !== $row->okay ) {
			if ( ! in_array( 'other', $yes, true ) ) {
				return self::say( false, 'other', 'The new address is on another website: ' . wp_parse_url( $row->new, PHP_URL_HOST ) . '. Is this right?' ) + array( 'ask' => 'other' );
			}
			$row->okay = $g::seal( $row );
		}
		$to = self::follow( $row );
		if ( 'circle' === $to['is'] ) {
			return self::say( false, 'circle', 'The new address leads back to the old one, so a visitor would go in a circle.' );
		}
		if ( 'gone' === $to['is'] ) {
			return self::say( false, 'dead', 'The new address does not open: ' . self::read( $to['url'] ) . ' answers ' . $to['code'] . '.' );
		}
		if ( 'other' === $to['is'] ) {
			return self::say( false, 'other', 'The new address goes on to another website: ' . wp_parse_url( $to['url'], PHP_URL_HOST ) . '. Is this right?' ) + array( 'ask' => 'other' );
		}
		if ( 'unsure' === $to['is'] && ! in_array( 'unsure', $yes, true ) ) {
			return self::say( false, 'unsure', 'GuardNgin could not test the new address: it ' . self::why( $to ) . '. Open it yourself. Does it work?' ) + array( 'ask' => 'unsure' );
		}
		$row->tested = 'unsure' === $to['is'] ? null : gmdate( 'Y-m-d H:i:s' );
		if ( $to['short'] ) {
			$new = GuardNgin_Redirect_List::address( $to['url'] );
			if ( is_string( $new ) && $new !== $row->new ) {
				$row->new  = $new;
				$row->okay = $row->okay ? $g::seal( $row ) : '';
				$more      = ' The new address goes on to ' . self::read( $new ) . ', so that one was saved.';
				if ( $own && $g::is_own( $g::absolute( $new ) ) && $g::fits( $row, ...$g::parts( $new ) ) && 'one' === $row->kind && ! $row->strict ) {
					return self::say( false, 'circle', 'The new address leads back to the old one, so a visitor would go in a circle.' );
				}
			}
		}
		// The old address: nothing may be there. Not asked again when only the new one has changed.
		if ( ! $was || $was->old !== $row->old || $was->kind !== $row->kind || ! $was->active ) {
			$is = self::ask( array( array( $g::absolute( $row->old ), 'none' ) ) )[0];
			if ( 'yes' === $is['page'] || ( '' === $is['page'] && $is['code'] >= 200 && $is['code'] < 300 ) ) {
				if ( ! $row->early ) {
					return self::say( false, 'exists', 'The old address is a page that exists. Set that page to "Draft" first, or change its address in the editor: then GuardNgin makes the redirect by itself.' );
				}
			} elseif ( 'same' === $is['page'] ) {
				// /?id=12 shows the home page: WordPress does not know "id". So the redirect has to come before the page.
				$row->early = 1;
			} elseif ( $is['code'] >= 300 && $is['code'] < 400 ) {
				return self::say( false, 'taken', 'The server or another plugin sends visitors of the old address to ' . self::read( $is['to'] ) . ' already. A redirect here would never be used.' );
			} elseif ( 'no' !== $is['page'] && ! in_array( $is['code'], array( 404, 410 ), true ) && ! in_array( 'unsure', $yes, true ) ) {
				return self::say( false, 'unsure', 'GuardNgin could not test the old address: it ' . self::why( $is ) . '. Open it yourself. Is it "not found"?' ) + array( 'ask' => 'unsure' );
			}
		}
		return self::say( true, 'saved', 'Saved.' . $more );
	}

	/**
	 * Go from the new address to its end.
	 *
	 * @param object $row  Redirect.
	 * @param bool   $free For the look at a redirect that is there: any way is good, and another website is never asked.
	 * @return array is = open, gone, circle, unsure, other. url = the end, code, slow, short = the end is another page, for good. self = the
	 *               circle comes back to this redirect. Else it is one behind it, and this redirect has no part in it.
	 */
	public static function follow( $row, $free = false ) {
		$g     = 'GuardNgin_Redirects';
		$url   = $g::absolute( strtok( $row->new, '#' ) );
		$end   = array( 'url' => $url, 'short' => false, 'self' => false );
		$first = $g::is_own( $url );
		$page  = self::page( $url );
		// The part after # is known only to the browser, which takes it along. So an address with one is never replaced.
		$short = ! strpos( $row->new, '#' );
		for ( $i = 0; $i <= self::HOPS; $i++ ) {
			$is  = self::ask( array( array( $url, '' ) ) )[0];
			$end = array( 'url' => $url, 'code' => $is['code'], 'slow' => $is['slow'], 'short' => $i > 0 && $short && self::page( $url ) !== $page, 'self' => false );
			if ( $is['code'] >= 200 && $is['code'] < 300 ) {
				return array( 'is' => 'open' ) + $end;
			}
			if ( $is['code'] >= 300 && $is['code'] < 400 && '' !== $is['to'] ) {
				$url   = strtok( $is['to'], '#' );
				// Only a step for good is taken over: a page can send visitors to their language, or to the login.
				$short = $short && in_array( $is['code'], array( 301, 308 ), true ) && ! strpos( $is['to'], '#' );
				if ( $g::is_own( $url ) && 'regex' !== $row->kind && 'one' === $row->kind && $g::fits( $row, ...$g::parts( $url ) ) ) {
					return array( 'is' => 'circle', 'self' => true ) + $end;
				}
				if ( $free ? ! $g::is_own( $url ) : $first && ! $g::is_own( $url ) && $g::seal( $row ) !== $row->okay ) {
					return array( 'is' => 'other', 'url' => $url ) + $end;
				}
				continue;
			}
			return array( 'is' => in_array( $is['code'], array( 404, 410, 500 ), true ) ? 'gone' : 'unsure' ) + $end;
		}
		return array( 'is' => 'circle' ) + $end;
	}

	/**
	 * Which page is this? Without its query, the slash at the end and capital letters. An address that differs only by these is no better one:
	 * the query can be from another redirect, or from an advertisement.
	 *
	 * @param string $url Address or path.
	 * @return string
	 */
	public static function page( $url ) {
		$g   = 'GuardNgin_Redirects';
		$url = $g::absolute( (string) strtok( $url, '?#' ) );
		return $g::is_own( $url ) ? $g::key( $g::parts( $url )[0] ) : strtolower( rtrim( $url, '/' ) );
	}

	/**
	 * Does a visitor get the redirect that was saved? A cache in front of WordPress can still have the old page.
	 *
	 * @param array $rows Redirects.
	 * @return array For each one: empty, or a sentence.
	 */
	public static function prove( $rows ) {
		$g    = 'GuardNgin_Redirects';
		$rows = array_filter(
			$rows,
			static function ( $row ) {
				return $row->active;
			}
		) + array_fill_keys( array_keys( $rows ), null );
		$ask  = array();
		foreach ( array_filter( $rows ) as $n => $row ) {
			GuardNgin_Redirect_List::forget( array( $row->old ) );
			$ask[ $n ] = array( $g::absolute( $row->old ), '', true );
		}
		$out   = array();
		$is    = self::ask( $ask );
		$saved = $g::other() ? array() : array_filter(
			$is,
			static function ( $one ) {
				return 200 === $one['code'];
			}
		);
		if ( $saved ) {
			// The page was here a short time ago, and a cache that cannot forget one address still has it.
			GuardNgin_Redirect_List::forget( array(), 1 );
			$is = self::ask( array_intersect_key( $ask, $saved ) ) + $is;
		}
		foreach ( $rows as $n => $row ) {
			$out[ $n ] = '';
			if ( $row && 0 !== $is[ $n ]['code'] && 'GuardNgin' !== $is[ $n ]['by'] ) {
				$out[ $n ] = 'Saved, but a visitor does not get it yet: the old address ' . self::why( $is[ $n ] ) . '. ' . ( $g::other() ? 'The Redirection plugin comes first.' : 'Empty the cache of this website once, and the one of Cloudflare or of the hosting company too.' );
			}
		}
		return $out;
	}

	/**
	 * What an address answered, as part of a sentence.
	 *
	 * @param array $is Answer.
	 * @return string
	 */
	public static function why( $is ) {
		return $is['code'] ? 'answers ' . $is['code'] : ( empty( $is['slow'] ) ? 'gives no answer' : 'gives no answer within ' . self::WAIT . ' seconds' );
	}

	/**
	 * An address for a person.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function read( $url ) {
		$g   = 'GuardNgin_Redirects';
		$own = $g::is_own( $g::absolute( $url ) );
		$url = $own ? preg_replace( '~^https?://[^/?#]+~i', '', $url ) : $url;
		return $g::plain( '' === $url ? '/' : $url );
	}

	/**
	 * Ask addresses as a visitor, without following. Some at the same time where PHP can do that.
	 *
	 * @param array $list Address, look ("", none, only), and true = do not use an answer of before.
	 * @return array For each one: code (0 = no answer), to = where it leads, page = yes, no, same or empty, by = who sent it on, slow.
	 */
	public static function ask( $list ) {
		$out  = array();
		$todo = array();
		foreach ( $list as $n => $one ) {
			$key = $one[1] . ' ' . $one[0];
			if ( empty( $one[2] ) && isset( self::$known[ $key ] ) ) {
				$out[ $n ] = self::$known[ $key ];
			} else {
				$todo[ $key ][] = $n;
			}
		}
		foreach ( array_chunk( $todo, self::lines(), true ) as $part ) {
			$got = self::send( array_keys( $part ) );
			foreach ( $part as $key => $all ) {
				self::$known[ $key ] = $got[ $key ];
				foreach ( $all as $n ) {
					$out[ $n ] = $got[ $key ];
				}
			}
		}
		return $out;
	}

	/**
	 * How many requests at the same time? For the timer only one: nobody waits for it, and visitors need the places.
	 *
	 * @return int
	 */
	private static function lines() {
		return wp_doing_cron() ? 1 : self::LINES;
	}

	/**
	 * Send some requests.
	 *
	 * @param array $keys "look address".
	 * @return array Key => answer.
	 */
	private static function send( $keys ) {
		$out  = array();
		$ask  = array();
		$wait = GuardNgin_Job::cap( self::WAIT );
		foreach ( $keys as $key ) {
			list( $look, $url ) = explode( ' ', $key, 2 );
			$ask[ $key ]        = array(
				'url'     => self::encoded( $url ),
				'headers' => $look ? array( GuardNgin_Redirects::HEADER => GuardNgin_Redirects::look( $look ) ) : array(),
			);
		}
		$multi = count( $ask ) > 1 && class_exists( '\WpOrg\Requests\Requests' ) && function_exists( 'curl_multi_exec' ) && ! defined( 'WP_PROXY_HOST' ) && ! defined( 'WP_HTTP_BLOCK_EXTERNAL' );
		if ( $multi ) {
			try {
				$got = \WpOrg\Requests\Requests::request_multiple(
					$ask,
					array(
						'timeout'          => $wait,
						'connect_timeout'  => $wait,
						'useragent'        => 'Mozilla/5.0 (compatible; GuardNgin/' . GUARDNGIN_VERSION . ')',
						'follow_redirects' => false,
						'max_bytes'        => 1024,
						'verify'           => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
					)
				);
				foreach ( $got as $key => $r ) {
					if ( is_object( $r ) && isset( $r->status_code, $r->headers ) && $r->status_code ) {
						$h = array();
						foreach ( array( 'location', strtolower( GuardNgin_Redirects::ANSWER ), 'x-redirect-by' ) as $name ) {
							$h[ $name ] = (string) $r->headers[ $name ];
						}
						$out[ $key ] = self::answer( (int) $r->status_code, $h, $ask[ $key ]['url'], 0 );
					}
				}
			} catch ( Throwable $e ) {
				$out = array();
			}
		}
		foreach ( array_diff( $keys, array_keys( $out ) ) as $key ) {
			$r           = GuardNgin_Tools::get( $ask[ $key ]['url'], array( 'redirection' => 0, 'timeout' => $wait, 'headers' => $ask[ $key ]['headers'], 'limit_response_size' => 1024 ) );
			$out[ $key ] = self::answer( $r['code'], $r['headers'], $ask[ $key ]['url'], $r['slow'] );
		}
		return $out;
	}

	/**
	 * One answer.
	 *
	 * @param int    $code Code.
	 * @param array  $h    Headers.
	 * @param string $url  Address that was asked.
	 * @param int    $slow Seconds until it gave up.
	 * @return array
	 */
	private static function answer( $code, $h, $url, $slow ) {
		$one = static function ( $name ) use ( $h ) {
			$v = isset( $h[ $name ] ) ? $h[ $name ] : '';
			return trim( (string) ( is_array( $v ) ? end( $v ) : $v ) );
		};
		$to  = $code >= 300 && $code < 400 ? $one( 'location' ) : '';
		return array(
			'code' => $code,
			'to'   => '' === $to ? '' : WP_Http::make_absolute_url( $to, $url ),
			'page' => $one( strtolower( GuardNgin_Redirects::ANSWER ) ),
			'by'   => $one( 'x-redirect-by' ),
			'slow' => $slow,
		);
	}

	/**
	 * An address as a browser sends it.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function encoded( $url ) {
		return preg_replace_callback(
			'~[^\x21-\x7E]|["<>\\\\^`{|}]~',
			static function ( $m ) {
				return rawurlencode( $m[0] );
			},
			$url
		);
	}
}
