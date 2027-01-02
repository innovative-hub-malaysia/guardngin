<?php
/**
 * The parts of a page that people need: its forms with their fields, its menu, its styles and scripts. Counted before and after an update.
 *
 * What this cannot see: a broken layout, a script that does something wrong, whether a form can be sent, an order. The texts for people say so, see TOLD.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Update_Parts
 */
class GuardNgin_Update_Parts {

	/** What the tests of an update see, and what not. */
	const TOLD = 'GuardNgin looked whether the pages, the menu, the forms and the styles are still there, and opened the home page as a phone too. It did not send a form or try an order, and it cannot see a broken layout, on a computer or on a phone.';

	/** Files that are asked for on one page, and the seconds for all of them. After the update the website is closed for so long. */
	const FILES   = 20;
	const SECONDS = 10;

	/** Letters of new styles inside the page that count as a stylesheet: some makers put a small one into the page. */
	const INLINE = 200;

	/** Bytes of a stylesheet that are read, to see whether the page uses it. */
	const SHEET = 262144;

	/** The plugin or theme of now, as in its addresses: /plugins/name/. @var string */
	private static $own = '';

	/**
	 * Which plugin or theme is it about?
	 *
	 * @param string $path Its folder.
	 */
	public static function about( $path ) {
		self::$own = '/' . basename( dirname( $path ) ) . '/' . basename( $path ) . '/';
	}

	/**
	 * Forms and menu of a page.
	 *
	 * @param string $body HTML.
	 * @return array forms: name => number of fields that a visitor can fill in. menu: number of different links.
	 */
	public static function read( $body ) {
		$body  = (string) preg_replace( '~<(script|style|template)\b.*?</\1>|<!--.*?-->~is', '', $body );
		$body  = GuardNgin_Attribute::plain( $body );
		$forms = array();
		preg_match_all( '~<form\b([^>]*)>(.*?)</form>~is', $body, $all, PREG_SET_ORDER );
		foreach ( $all as $f ) {
			$name = self::name( $f[1] );
			for ( $key = $name, $n = 2; isset( $forms[ $key ] ); $n++ ) {
				$key = "$name $n";
			}
			$forms[ $key ] = 0;
			preg_match_all( '~<(input|textarea|select)\b([^>]*)~i', $f[2], $fields, PREG_SET_ORDER );
			foreach ( $fields as $x ) {
				$forms[ $key ] += 'input' === strtolower( $x[1] ) && preg_match( '~\btype\s*=\s*["\']?(hidden|submit|button|image|reset)\b~i', $x[2] ) ? 0 : 1;
			}
		}
		// The new checkout of WooCommerce is built by the browser. In the page there are only its empty places.
		if ( preg_match( '~\bwp-block-woocommerce-checkout\b~', $body ) ) {
			$forms['checkout block'] = preg_match_all( '~\bdata-block-name=["\']woocommerce/checkout-~i', $body );
		}
		$link = '<a\b[^>]*?\bhref\s*=\s*["\']([^"\']*)';
		preg_match_all( '~<li\b[^>]*\b(?:menu-item|wp-block-navigation-item)\b[^>]*>\s*' . $link . '~i', $body, $all );
		$menu = $all[1];
		if ( ! $menu && preg_match_all( '~<nav\b.*?</nav>~is', $body, $navs ) ) {
			preg_match_all( "~$link~i", implode( ' ', $navs[0] ), $all );
			$menu = $all[1];
		}
		$menu = array_map(
			static function ( $url ) {
				return preg_replace( '~([?&]|&amp;|&#038;)guardngin_look=\d+~', '', $url );
			},
			$menu
		);
		return array( 'forms' => $forms, 'menu' => count( array_unique( $menu ) ) );
	}

	/**
	 * Name of a form. Numbers and keys in it can be others each time.
	 *
	 * @param string $head Inside of the tag.
	 * @return string
	 */
	private static function name( $head ) {
		foreach ( array( 'id', 'name', 'class', 'action' ) as $key ) {
			if ( preg_match( '~(?<![\w-])' . $key . '\s*=\s*(["\'])\s*([^"\'\s?#]+)~i', $head, $m ) ) {
				return substr( (string) preg_replace( '~(?=[a-f]*\d)[0-9a-f]{6,}|(?<=[_-])\d+|\d{2,}~i', 'N', $m[2] ), 0, 60 );
			}
		}
		return 'form';
	}

	/**
	 * Styles and scripts that a page loads from this website, and which of them are not there. Not all are asked for: the files of
	 * WordPress and of other plugins are the same as before the update.
	 *
	 * @param string     $body  HTML.
	 * @param array      $heads More headers.
	 * @param array|null $was   The same page before the update. Null = this is before.
	 * @param float      $wait  Seconds for all of them.
	 * @return array files: key => 1. own: stylesheets of the plugin. used: how many of them the page needs (only before the update).
	 *               scripts: the ones of the plugin. inline: letters of styles in the page. dead: key => what is wrong.
	 *               blind: the server refuses all of them, so nobody can say anything about files. No key of GuardNgin_Update_Pages::look().
	 */
	public static function files( $body, $heads = array(), $was = null, $wait = self::SECONDS ) {
		$end   = GuardNgin_Pace::clock() + min( self::SECONDS, $wait ); // join 1517: without the rests.
		$out   = array( 'files' => array(), 'own' => 0, 'used' => 0, 'scripts' => 0, 'inline' => 0, 'dead' => array(), 'blind' => false );
		$asked = 0;
		preg_match_all( '~<style\b[^>]*>(.*?)</style>~is', $body, $m );
		$out['inline'] = strlen( implode( '', $m[1] ) );
		foreach ( self::named( $body ) as $url ) {
			$path                 = (string) wp_parse_url( $url, PHP_URL_PATH );
			$key                  = substr( md5( $path ), 0, 10 );
			$own                  = '' !== self::$own && false !== strpos( $path, self::$own );
			$known                = $was && isset( $was['files'][ $key ] );
			$out['files'][ $key ] = 1;
			$sheet                = $own && '.css' === substr( $path, -4 );
			$out['own']          += $sheet ? 1 : 0;
			$out['used']         += $sheet ? 1 : 0;
			$out['scripts']      += $own && ! $sheet ? 1 : 0;
			// Made by a plugin while the website runs, so an update can have deleted it.
			$made = ! preg_match( '~/(plugins|themes|mu-plugins|wp-includes|wp-admin)/~', $path );
			if ( ! ( $own || $made || ( $was && ! $known ) ) || $asked >= self::FILES || GuardNgin_Pace::clock() > $end - 1 ) {
				continue;
			}
			++$asked;
			$r = GuardNgin_Tools::get( add_query_arg( 'guardngin_look', wp_rand( 1000000, 9999999 ), $url ), array( 'own_time' => true /* join 1517 */, 'timeout' => min( 5, $end - GuardNgin_Pace::clock() ), 'headers' => $heads + array( 'Cache-Control' => 'no-cache', 'X-GuardNgin-Look' => '1' ), 'limit_response_size' => $sheet && ! $was ? self::SHEET : 1024, 'sslverify' => apply_filters( 'https_local_ssl_verify', false, $url ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- filter of WordPress.
			if ( 200 !== $r['code'] ) {
				$out['dead'][ $key ] = 'loads a file that is not there (' . basename( $path ) . ')';
			} elseif ( '' === trim( $r['body'] ) && ( $known || ! $own ) ) {
				$out['dead'][ $key ] = 'loads a file that is empty (' . basename( $path ) . ')'; // A new one of the maker can be meant so.
			} elseif ( $sheet && ! $was && ! self::needs( $body, $r['body'] ) ) {
				--$out['used'];
			}
		}
		$out['blind'] = $asked > 0 && count( $out['dead'] ) === $asked;
		return $out;
	}

	/**
	 * Can this stylesheet change anything on the page? Many makers load it everywhere, and one day only where it is needed.
	 *
	 * @param string $body HTML.
	 * @param string $css  Stylesheet.
	 * @return bool Also true when nobody can say.
	 */
	private static function needs( $body, $css ) {
		if ( strlen( $css ) >= self::SHEET ) {
			return true;
		}
		preg_match_all( '~\s(?:class|id)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~i', GuardNgin_Attribute::plain( (string) preg_replace( '~<(script|style)\b.*?</\1>|<link\b[^>]*>~is', '', $body ) ), $m );
		$there = array_flip( preg_split( '~\s+~', html_entity_decode( implode( ' ', array_merge( $m[1], $m[2] ) ), ENT_QUOTES ) ) );
		// What stands before the brackets. Inside of @media and others there are more of them.
		$css = preg_replace( array( '~/\*.*?\*/~s', '~@(?:import|charset)\b[^;]*;~i', '~\{[^{}]*\}~', '~\((?:[^()]++|(?R))*+\)~' ), array( '', '', ',', '' ), $css );
		$all = null === $css ? array() : array_filter( array_map( 'trim', preg_split( '~[,{}]~', $css ) ), 'strlen' );
		$all = preg_grep( '~^(?:@|(?::root|from|to|[\d.]+%)$)~i', $all, PREG_GREP_INVERT );
		foreach ( $all as $one ) {
			preg_match_all( '~[.#](-?(?:[_a-z]|[^\x00-\x7f]|\\\\.)(?:[\w-]|[^\x00-\x7f]|\\\\.)*)~i', $one, $m );
			if ( ! array_diff_key( array_flip( array_map( 'stripslashes', $m[1] ) ), $there ) ) {
				return true; // All of its names are on the page, or it has none, such as "a".
			}
		}
		return ! $all;
	}

	/**
	 * Addresses of the styles and scripts, the styles first.
	 *
	 * @param string $body HTML.
	 * @return array
	 */
	private static function named( $body ) {
		$body = (string) preg_replace( '~<!--.*?-->~s', '', $body );
		$all  = array( 'link' => array(), 'script' => array() );
		preg_match_all( '~<(link|script)\s[^>]*>~i', $body, $m, PREG_SET_ORDER );
		foreach ( $m as $tag ) {
			$kind           = strtolower( $tag[1] );
			$all[ $kind ][] = (string) GuardNgin_Attribute::get( $tag[0], 'link' === $kind ? 'href' : 'src' );
		}
		$out = array();
		foreach ( array_filter( array_merge( $all['link'], $all['script'] ), 'strlen' ) as $url ) {
			$url = WP_Http::make_absolute_url( $url, home_url( '/' ) );
			if ( preg_match( '~\.(css|js)$~i', (string) wp_parse_url( $url, PHP_URL_PATH ) ) && GuardNgin_Tools::same_site( $url ) ) {
				$out[ $url ] = 1;
			}
		}
		return array_keys( $out );
	}

	/**
	 * What is gone?
	 *
	 * @param array $was Before: forms, menu, and perhaps the ones of files().
	 * @param array $now After.
	 * @return string End of a sentence. Empty = nothing.
	 */
	public static function worse( $was, $now ) {
		$gone = array_keys( array_diff_key( $was['forms'], $now['forms'] ) );
		if ( $gone && count( $now['forms'] ) < count( $was['forms'] ) ) {
			return 'lost its form "' . $gone[0] . '"';
		}
		foreach ( array_intersect_key( $was['forms'], $now['forms'] ) as $name => $n ) {
			if ( self::less( $n, $now['forms'][ $name ] ) ) {
				return 'has fewer fields in its form "' . $name . '" (' . $now['forms'][ $name ] . ', before ' . $n . ')';
			}
		}
		if ( $gone && self::less( array_sum( $was['forms'] ), array_sum( $now['forms'] ) ) ) {
			return 'has fewer fields in its forms (' . array_sum( $now['forms'] ) . ', before ' . array_sum( $was['forms'] ) . ')';
		}
		if ( self::less( $was['menu'], $now['menu'] ) ) {
			return $now['menu'] ? 'has fewer links in its menu (' . $now['menu'] . ', before ' . $was['menu'] . ')' : 'lost its menu';
		}
		if ( ! isset( $was['files'], $now['files'] ) ) {
			return '';
		}
		$dead = $was['blind'] ? array() : array_diff_key( $now['dead'], $was['dead'] );
		if ( $dead ) {
			return reset( $dead );
		}
		$used = ! isset( $was['used'] ) || $was['used'] || ! empty( $now['scripts'] );
		return $used && $was['own'] && ! $now['own'] && $now['inline'] < $was['inline'] + self::INLINE ? 'does not load its styles any more' : '';
	}

	/**
	 * Is so much gone that it is no small change of the maker? Everything, or two and more than a quarter.
	 *
	 * @param int $was Before.
	 * @param int $now After.
	 * @return bool
	 */
	private static function less( $was, $now ) {
		return $was > 0 && ( ! $now || ( $was - $now >= 2 && $now < 0.75 * $was ) );
	}
}
