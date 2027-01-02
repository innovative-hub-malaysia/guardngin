<?php
/**
 * Do the pages of this website look the same as before a change of the cache? In small parts, because a slow website needs longer
 * than PHP may run.
 *
 * Every page is asked past the cache, and with its plain address as a visitor does. Only what was good before can be worse
 * afterwards. Nobody sees here what a browser does with the page: it says so where it matters.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Page_Test
 */
class GuardNgin_Page_Test {

	/** Seconds: one question may take so long, and after so many of them no new one begins in this request. */
	const ONE  = 10;
	const SOFT = 12;

	/** A page that gave no answer is asked so many times, in another request each time. */
	const TRIES = 3;

	/** The second one, which the tests change. @var int */
	public static $soft = self::SOFT;

	/** Not more CSS and JS files than this in one test. */
	const FILES = 80;

	/** A page with less than this part of its text is not complete. */
	const LESS = 0.7;

	/**
	 * The pages: home, one of each kind, the login, and the home page without https or with the other name (www).
	 *
	 * @return array Name => address.
	 */
	public static function pages() {
		$out  = GuardNgin_Tools::sample_pages() + array( 'login' => wp_login_url() );
		$home = home_url( '/' );
		$host = (string) wp_parse_url( $home, PHP_URL_HOST );
		if ( 0 === strpos( $home, 'https://' ) ) {
			$out['door-http'] = 'http://' . substr( $home, 8 );
		}
		if ( false !== strpos( $host, '.' ) && ! filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$other           = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
			$out['door-www'] = (string) preg_replace( '~//' . preg_quote( $host, '~' ) . '~', '//' . $other, $home, 1 );
		}
		return $out;
	}

	/**
	 * Begin a test.
	 *
	 * @param array|null $was   What the pages were before. Null = this one finds it out.
	 * @param array|null $pages Name => address. Null = those of pages().
	 * @param bool       $twice For $pages, which are asked with exactly these addresses: the home page twice, so that it comes from the cache once.
	 * @return array State for go().
	 */
	public static function start( $was = null, $pages = null, $twice = false ) {
		$asks = array();
		foreach ( null === $pages ? self::pages() : $pages as $name => $url ) {
			if ( null !== $was && empty( $was[ $name ]['good'] ) ) {
				continue; // It was not good before, or it is new: nothing to compare with.
			}
			// Past the cache, then as a visitor: the first time the page can be saved, the second time it comes from the cache.
			$hows = 0 === strpos( $name, 'door-' ) ? array( 'door' ) : array( 'past', 'plain', 'plain' );
			foreach ( null === $pages ? $hows : array_fill( 0, $twice && 'home' === $name ? 2 : 1, 'plain' ) as $how ) {
				$asks[] = array( $name, $url, $how );
			}
		}
		return array( 'was' => $was, 'asks' => $asks, 'now' => array(), 'no' => 0, 'files' => array(), 'seen' => 0 );
	}

	/**
	 * Go on with it, as long as there is time.
	 *
	 * @param array $t State, changed here.
	 * @return array|string|null Null = go on in the next request. Without "was": what the pages are. With it: empty = everything is as
	 *                           before, else a sentence what is worse.
	 */
	public static function go( &$t ) {
		$start = microtime( true );
		$first = true;
		$time  = static function () use ( $start, &$first ) {
			// join 160: the website rests between two questions, as far as this request has the time. The first one always comes.
			$is    = $first || ( microtime( true ) - $start < self::$soft && ! GuardNgin_Pace::is_late( self::one() ) && GuardNgin_Pace::rest( self::one() ) );
			$first = false;
			return $is;
		};
		while ( $t['asks'] ) {
			if ( ! $time() ) {
				return null;
			}
			list( $name, $url, $how ) = $t['asks'][0];
			$was = isset( $t['was'][ $name ] ) ? $t['was'][ $name ] : null;
			$is  = 'door' === $how ? self::door( $url ) : self::page( 'past' === $how ? add_query_arg( 'guardngin', wp_rand(), $url ) : $url, 'phone' === $name );
			if ( ! $is || ( ! $is['code'] && $was ) ) {
				if ( ++$t['no'] < self::TRIES ) {
					return null; // Another request asks again: the server may only be busy.
				}
				if ( $was ) {
					return self::name( $name ) . ' gave no answer.';
				}
				$is = array( 'code' => 0, 'good' => false, 'title' => null, 'forms' => 0, 'text' => 0, 'files' => array(), 'bad' => array() );
			}
			$t['no'] = 0;
			$bad     = $was ? self::worse( $was, $is ) : '';
			if ( $bad ) {
				return self::name( $name ) . ' ' . $bad;
			}
			$t['files'] += array_fill_keys( $is['files'], $name );
			$is['files'] = array();
			if ( isset( $t['now'][ $name ] ) ) {
				// What is not the same in answers one after the other cannot be compared later.
				$old         = $t['now'][ $name ];
				$is['good']  = $is['good'] && $old['good'];
				$is['title'] = $is['title'] === $old['title'] ? $is['title'] : null;
				$is['forms'] = min( $is['forms'], $old['forms'] );
				$is['text']  = min( $is['text'], $old['text'] );
			}
			$t['now'][ $name ] = $is;
			array_shift( $t['asks'] );
		}
		if ( null === $t['was'] && empty( $t['now']['home']['good'] ) ) {
			return 'The home page gives no good answer to GuardNgin.';
		}
		foreach ( array_slice( $t['files'], $t['seen'], max( 0, self::FILES - $t['seen'] ) ) as $url => $name ) {
			// A file that was broken before says nothing about the change.
			$known = isset( $t['was'][ $name ]['bad'] ) && in_array( crc32( $url ), $t['was'][ $name ]['bad'], true );
			if ( ! $known ) {
				if ( ! $time() ) {
					return null;
				}
				if ( ! self::file( $url ) ) {
					if ( null === $t['was'] ) {
						$t['now'][ $name ]['bad'][] = crc32( $url );
					} elseif ( ++$t['no'] < self::TRIES ) {
						return null; // It can be made in this moment.
					} else {
						return 'A ' . ( preg_match( '~\.css(?:$|\?)~i', $url ) ? 'CSS' : 'JavaScript' ) . ' file of ' . lcfirst( self::name( $name ) ) . ' cannot be opened.';
					}
				}
			}
			$t['no'] = 0;
			++$t['seen'];
		}
		return null === $t['was'] ? $t['now'] : '';
	}

	/**
	 * join 160: so long one question may take. A slow website needs longer, and that is no fault of a change.
	 *
	 * @return float Seconds.
	 */
	private static function one() {
		return GuardNgin_Pace::is_slow() ? max( self::ONE, GuardNgin_Pace::patience() ) : self::ONE;
	}

	/**
	 * A page in words.
	 *
	 * @param string $name Name of it.
	 * @return string
	 */
	private static function name( $name ) {
		$names = array( 'home' => 'The home page', 'login' => 'The login page', /* lane security-switch */ 'form' => 'The page with the form', 'post' => 'A post', 'page' => 'A page', 'gallery' => 'A page with a gallery', 'phone' => 'The home page on a phone', 'door-http' => 'The address without https', 'door-www' => 'The other address of the website (with or without www)' );
		return isset( $names[ $name ] ) ? $names[ $name ] : 'A page of the kind "' . $name . '"';
	}

	/**
	 * Look at an address that is only a redirect to the real one.
	 *
	 * @param string $url Address.
	 * @return array No answer is an answer here: many websites have no other name.
	 */
	private static function door( $url ) {
		$r  = GuardNgin_Tools::get( $url, array( 'own_time' => true /* join 160: go() has looked at the time. */, 'timeout' => self::one(), 'redirection' => 0 ) );
		$to = isset( $r['headers']['location'] ) ? (array) $r['headers']['location'] : array();
		$to = (string) end( $to );
		return array( 'code' => $r['code'], 'good' => $r['code'] >= 300 && $r['code'] < 400, 'to' => wp_parse_url( $to, PHP_URL_SCHEME ) . '://' . wp_parse_url( $to, PHP_URL_HOST ), 'files' => array(), 'door' => true );
	}

	/**
	 * Look at one page.
	 *
	 * @param string $url   Address.
	 * @param bool   $phone As a phone.
	 * @return array|null Null = no answer, or the server has too much to do.
	 */
	private static function page( $url, $phone = false ) {
		$r = GuardNgin_Tools::get( $url, array( 'own_time' => true, 'timeout' => self::one(), 'redirection' => 2 ) + ( $phone ? array( 'user-agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 GuardNgin' ) : array() ) );
		return $r['code'] && ! in_array( $r['code'], array( 429, 503, 508 ), true ) ? self::parts( $r ) : null;
	}

	/**
	 * What can be compared of a page. No text of it is kept.
	 *
	 * @param array $r See GuardNgin_Tools::get().
	 * @return array
	 */
	private static function parts( $r ) {
		$b    = $r['body'];
		$text = (string) preg_replace( array( '~<!--.*?-->~s', '~<(script|style|noscript|svg|template)\b.*?</\1\s*>~is', '~<[^>]*>~', '~\s+~' ), array( '', '', ' ', ' ' ), $b );
		$end  = false !== stripos( $b, '</html>' );
		$err  = (bool) preg_match( '~<b>(?:Fatal|Parse) error</b>:|id="error-page"~i', $b );
		return array(
			'code'  => $r['code'],
			'good'  => 200 === $r['code'] && $end && ! $err,
			'title' => preg_match( '~<title[^>]*>(.*?)</title>~is', $b, $m ) ? crc32( trim( $m[1] ) ) : 0,
			'forms' => preg_match_all( '~<form\b~i', (string) preg_replace( '~<(script|template)\b.*?</\1\s*>~is', '', $b ) ),
			'text'  => strlen( $text ),
			'files' => self::files( $b ),
			'bad'   => array(),
		);
	}

	/**
	 * Addresses of the CSS and JS files of this website in a page.
	 *
	 * @param string $b Page.
	 * @return string[]
	 */
	private static function files( $b ) {
		$b   = (string) preg_replace( '~<!--.*?-->~s', '', $b );
		$out = array();
		preg_match_all( '~<(?:link|script)\b[^>]*>~i', $b, $m );
		foreach ( $m[0] as $tag ) {
			$is_link = 'l' === strtolower( $tag[1] );
			$a       = GuardNgin_Attribute::all( $tag ) + array( 'rel' => '', 'href' => '', 'src' => '', 'data-rocket-src' => '' );
			$file    = trim( $is_link ? $a['href'] : ( '' === $a['src'] ? $a['data-rocket-src'] : $a['src'] ) );
			if ( ( $is_link && ! preg_match( '~\bstylesheet~i', $a['rel'] ) ) || '' === $file ) {
				continue;
			}
			$url = WP_Http::make_absolute_url( $file, home_url( '/' ) );
			if ( preg_match( '~^https?:~', $url ) && GuardNgin_Tools::same_site( $url ) ) {
				$out[] = $url;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Can such a file be opened, and is it one?
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	private static function file( $url ) {
		$r    = GuardNgin_Tools::get( $url, array( 'own_time' => true, 'timeout' => self::one(), 'redirection' => 1, 'limit_response_size' => 4 * KB_IN_BYTES ) );
		$type = isset( $r['headers']['content-type'] ) ? implode( ' ', (array) $r['headers']['content-type'] ) : '';
		return 200 === $r['code'] && false === stripos( $type, 'text/html' );
	}

	/**
	 * What is worse now?
	 *
	 * @param array $was Before.
	 * @param array $now Now.
	 * @return string Empty = nothing. Else the end of a sentence.
	 */
	public static function worse( $was, $now ) {
		if ( ! $was['good'] ) {
			return '';
		}
		if ( ! empty( $was['door'] ) ) {
			return $now['good'] && $now['to'] === $was['to'] ? '' : 'does not lead to the real address any more.';
		}
		if ( ! $now['good'] ) {
			return 200 === $now['code'] ? 'is not complete any more.' : 'has an error now (' . $now['code'] . ').';
		}
		if ( null !== $was['title'] && null !== $now['title'] && $was['title'] !== $now['title'] ) {
			return 'has another title now.';
		}
		if ( $now['forms'] < $was['forms'] ) {
			return 'has a form less now.';
		}
		return $now['text'] < self::LESS * $was['text'] ? 'has much less text now.' : '';
	}
}
