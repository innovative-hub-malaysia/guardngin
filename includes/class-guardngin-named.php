<?php
/**
 * An address is missing, and visitors came to it from a page of this website. Does the page still name it?
 *
 * The list of missing addresses keeps a line for 30 days, also when somebody has corrected the page an hour later. So GuardNgin
 * opens the pages as a visitor and looks. Over is only what was seen: the address works again, or every page that visitors came from
 * was opened and none names it any more. When browsers ask for it again after that, a script or the styles make the address: then
 * it is open again.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Named
 */
class GuardNgin_Named {

	/** So many addresses, and so many pages for one address, are looked at. The rest stays as it was. */
	const ADDRESSES = 20;
	const PAGES     = 5;

	/** Seconds for all of them. */
	const SECONDS = 40;

	/** The styles that a cache has made are gone with every new cache. Then only quiet days show that it is over. */
	const QUIET = 7;

	/**
	 * Look at each of them.
	 *
	 * @param array         $list  Address => array( last = last visit from a page here, in the time of the website, pages = their paths ).
	 * @param array         $since Address => time when it was seen as over for the first time.
	 * @param GuardNgin_Job $job   Place.
	 * @return array|null Address => array( is = open, over or unknown, why = sentence, since ).
	 */
	public static function look( $list, $since, $job ) {
		$d = &$job->data;
		if ( ! isset( $d['named'] ) ) {
			$d['named']   = array();
			$d['bodies']  = array();
			$d['seconds'] = 0;
		}
		foreach ( array_slice( $list, 0, self::ADDRESSES, true ) as $url => $i ) {
			$url = (string) $url;
			if ( isset( $d['named'][ $url ] ) ) {
				continue;
			}
			if ( $d['seconds'] > self::SECONDS ) {
				break;
			}
			$start = GuardNgin_Pace::clock(); // lane gentle
			$is    = self::one( $url, $i, $d );
			$d['seconds'] += GuardNgin_Pace::clock() - $start;
			if ( null === $is ) {
				return null;
			}
			if ( 'over' === $is['is'] ) {
				$is['since'] = isset( $since[ $url ] ) ? (int) $since[ $url ] : time();
				if ( $i['last'] > wp_date( 'Y-m-d H:i:s', $is['since'] + HOUR_IN_SECONDS ) ) {
					$is = array( 'is' => 'open', 'why' => 'The text of the page does not name it any more, but browsers still ask for it. So a script or the styles make this address.' );
				}
			}
			$d['named'][ $url ] = $is;
		}
		return $d['named'];
	}

	/**
	 * Which of these addresses open? Redirection has only the visit that failed, and sometimes that was because of what stood behind
	 * the "?": with ?w=123 WordPress looks for a week, and says "not found" for a page that is there.
	 *
	 * @param array         $urls Addresses, without the part behind the "?".
	 * @param GuardNgin_Job $job  Place.
	 * @return array|null Address => true or false. One that nobody looked at is not in it. Null = the time of this request is up.
	 */
	public static function opens( $urls, $job ) {
		$d = $job->data + array( 'opens' => array(), 'took' => 0 );
		foreach ( array_slice( $urls, 0, self::ADDRESSES ) as $url ) {
			$url = (string) $url;
			if ( isset( $d['opens'][ $url ] ) ) {
				continue;
			}
			if ( $d['took'] > self::SECONDS ) {
				break;
			}
			if ( ! GuardNgin_Job::more( GuardNgin_Job::HARD - 12 ) ) {
				$job->data = $d;
				return null;
			}
			$start              = GuardNgin_Pace::clock();
			$code               = self::answer( $url );
			$d['opens'][ $url ] = $code >= 200 && $code < 300;
			$d['took']         += GuardNgin_Pace::clock() - $start;
		}
		$job->data = $d;
		return $d['opens'];
	}

	/**
	 * What does this address answer to a visitor, at the end of its redirects?
	 *
	 * @param string $url Address.
	 * @return int A missing picture leads to a page, for example to the home page: there is no picture, so that is 404. 0 = no answer.
	 */
	private static function answer( $url ) {
		$r    = self::open( $url, array( 'limit_response_size' => 2048 ) );
		$type = isset( $r['headers']['content-type'] ) ? implode( ' ', (array) $r['headers']['content-type'] ) : '';
		return $r['code'] >= 200 && $r['code'] < 300 && self::is_file( $url ) && ( '' === $type || false !== stripos( $type, 'text/html' ) ) ? 404 : $r['code'];
	}

	/**
	 * One address.
	 *
	 * @param string $url Address, without the name of the website.
	 * @param array  $i   See look().
	 * @param array  $d   What this round knows: bodies = path => what the page names, see page().
	 * @return array|null Null = the time of this request is up.
	 */
	private static function one( $url, $i, &$d ) {
		if ( ! GuardNgin_Job::more( GuardNgin_Job::HARD - 12 ) ) {
			return null;
		}
		$code = self::answer( $url );
		if ( $code >= 200 && $code < 300 ) {
			return array( 'is' => 'over', 'why' => 'The address works now.' );
		}
		if ( ! in_array( $code, array( 404, 410 ), true ) ) {
			return array( 'is' => 'unknown', 'why' => '' );
		}
		if ( count( $i['pages'] ) > self::PAGES ) {
			return array( 'is' => 'unknown', 'why' => '' );
		}
		$all = true;
		foreach ( $i['pages'] as $page ) {
			$key = md5( $page . "\n" . $url );
			if ( ! isset( $d['bodies'][ $key ] ) ) {
				if ( ! GuardNgin_Job::more( GuardNgin_Job::HARD - 12 ) ) {
					return null;
				}
				$d['bodies'][ $key ] = self::page( $page, $url, $i['last'] );
			}
			if ( 'yes' === $d['bodies'][ $key ] ) {
				return array( 'is' => 'open', 'why' => '' );
			}
			$all = $all && 'no' === $d['bodies'][ $key ];
		}
		return $all ? array( 'is' => 'over', 'why' => 'No page names it any more.' ) : array( 'is' => 'unknown', 'why' => '' );
	}

	/**
	 * Does this page name the address?
	 *
	 * @param string $page Path of the page.
	 * @param string $url  Address.
	 * @param string $last Last visit from a page here.
	 * @return string yes, no, or ? = the page could not be opened.
	 */
	private static function page( $page, $url, $last ) {
		$r = self::open( $page );
		if ( 200 === $r['code'] ) {
			if ( '' === trim( $r['body'] ) ) {
				return '?';
			}
			return self::names( $r['body'], $url ) ? 'yes' : 'no';
		}
		if ( ! in_array( $r['code'], array( 404, 410 ), true ) ) {
			return '?';
		}
		// The page is deleted, so nobody comes from it. A file with styles is made new under another name.
		return ! preg_match( '~\.css$~i', $page ) || $last < wp_date( 'Y-m-d H:i:s', time() - self::QUIET * DAY_IN_SECONDS ) ? 'no' : '?';
	}

	/**
	 * Is the address in this text? The name of a file counts wherever it stands, also in the settings of a script. The last part
	 * of a link counts only where an address can stand.
	 *
	 * @param string $text Page or styles.
	 * @param string $url  Address.
	 * @return bool
	 */
	public static function names( $text, $url ) {
		$plain = static function ( $t ) {
			return strtolower( rawurldecode( str_replace( '\\/', '/', html_entity_decode( $t, ENT_QUOTES ) ) ) );
		};
		$name  = preg_replace( '~^.*/~s', '', rtrim( $plain( $url ), '/' ) );
		if ( '' === $name ) {
			return true; // Not an address with a name: nobody can say that it is not there.
		}
		$name  = preg_quote( $name, '~' );
		$where = false !== strpos( $name, '\\.' ) ? "~(?<![\\w%.-])$name(?![\\w%-])~s" : "~[/\"'=(\\s]$name(?=[/\"'?#)\\\\]|$)~s";
		$found = preg_match( $where, $plain( $text ) );
		return 0 !== $found; // PHP could not search: that is no "no".
	}

	/**
	 * Is it the address of a file, and not of a page?
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	private static function is_file( $url ) {
		return (bool) preg_match( '~\.(?!html?$|php$)[a-z0-9]{2,5}$~i', $url );
	}

	/**
	 * Open an address of this website as a visitor. No answer is no finding about the server here.
	 *
	 * @param string $path Path.
	 * @param array  $args See GuardNgin_Tools::get().
	 * @return array
	 */
	private static function open( $path, $args = array() ) {
		$home = wp_parse_url( home_url( '/' ) );
		$url  = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . '/' . ltrim( str_replace( ' ', '%20', $path ), '/' );
		return GuardNgin_Sight::aside(
			static function () use ( $url, $args ) {
				return GuardNgin_Tools::get( $url, $args );
			}
		);
	}
}
