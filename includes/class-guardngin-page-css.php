<?php
/**
 * What the CSS of a page says, read without a browser.
 *
 * Only small questions have an answer here: which width does a phone get for a part of the page, and would an image change its shape when
 * its size stands in the code? Two rules are compared only when they have the same selector. Then the last one counts, and nothing has to be
 * guessed. How a page really looks only a browser knows.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Page_Css
 */
class GuardNgin_Page_Css {

	/** Width of a phone in px. */
	const PHONE = 390;

	/** Not more bytes of CSS than this for one page. */
	const MOST = 4 * MB_IN_BYTES;

	/** These only bring fonts. */
	const FONTS = '~^https?://(?:fonts\.googleapis\.com|fonts\.bunny\.net)/~i';

	/** @return string How a phone names itself. WP Rocket has other saved pages for it. */
	public static function phone() {
		return 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36 (compatible; GuardNgin/' . GUARDNGIN_VERSION . ')';
	}

	/**
	 * The CSS of a page.
	 *
	 * @param string $html Page.
	 * @return array first = rules of the critical CSS of WP Rocket, rules = all others in their order, whole = could everything be read?
	 */
	public static function read( $html ) {
		// In "noscript" WP Rocket names every file a second time.
		$html  = (string) preg_replace( '~<!--.*?-->|<noscript\b.*?</noscript>|<script\b.*?</script>~is', '', $html );
		$out   = array( 'first' => array(), 'rules' => array(), 'whole' => '' !== $html );
		$bytes = 0;
		preg_match_all( '~<style\b([^>]*)>(.*?)</style>|<link\b([^>]*)>~is', $html, $all, PREG_SET_ORDER );
		foreach ( $all as $m ) {
			$link = isset( $m[3] );
			$tag  = $link ? $m[3] : $m[1];
			if ( $link && ! preg_match( '~^stylesheet$~i', self::value( $tag, 'rel' ) ) && false === strpos( $tag, 'data-rocket-async' ) ) {
				continue;
			}
			$css = $link ? self::file( self::value( $tag, 'href' ), self::MOST - $bytes ) : $m[2];
			if ( null === $css ) {
				$out['whole'] = false;
				continue;
			}
			$bytes += strlen( $css );
			$rules  = self::rules( $css, self::value( $tag, 'media' ) );
			if ( null === $rules ) {
				$out['whole'] = false;
				continue;
			}
			$to         = ! $link && 'rocket-critical-css' === self::value( $tag, 'id' ) ? 'first' : 'rules';
			$out[ $to ] = array_merge( $out[ $to ], $rules );
		}
		return $out;
	}

	/**
	 * In which order does the CSS stand in a page?
	 *
	 * @param string $html Page.
	 * @return array|null Each: 0 path of the file, as it is without WP Rocket, or "*" for all files in one, or empty for CSS that is no file,
	 *                    1 only for paper? Fonts and the CSS of WP Rocket itself are left out. Null = the page cannot be read.
	 */
	public static function order( $html ) {
		$html = preg_replace( '~<!--.*?-->|<noscript\b.*?</noscript>|<script\b.*?</script>~is', '', $html );
		if ( null === $html || false === preg_match_all( '~<style\b([^>]*)>(.*?)</style>|<link\b([^>]*)>~is', $html, $all, PREG_SET_ORDER ) ) {
			return null;
		}
		$out = array();
		foreach ( $all as $m ) {
			$link = isset( $m[3] );
			$tag  = $link ? $m[3] : $m[1];
			$file = '';
			if ( $link ) {
				$url = WP_Http::make_absolute_url( self::value( $tag, 'href' ), home_url( '/' ) );
				if ( ( ! preg_match( '~^stylesheet$~i', self::value( $tag, 'rel' ) ) && false === strpos( $tag, 'data-rocket-async' ) ) || preg_match( self::FONTS, $url ) ) {
					continue;
				}
				$file = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
				// WP Rocket: /cache/min/1/<32 letters>.css is all files in one, /cache/min/1/<path> is one file made smaller.
				$file = preg_match( '~/cache/min/\d+/[0-9a-f]{32}\.css$~', $file ) ? '*' : ( preg_match( '~\.css$~i', $file ) ? ltrim( preg_replace( '~^.*?/cache/min/\d+/~', '', $file ), '/' ) : '' );
			} elseif ( '' === trim( $m[2] ) || preg_match( '~^(?:rocket|wpr)-~', self::value( $tag, 'id' ) ) ) {
				continue;
			}
			$out[] = array( $file, 'print' === strtolower( self::value( $tag, 'media' ) ) );
		}
		return $out;
	}

	/**
	 * The value of an attribute.
	 *
	 * @param string $tag  Inside of a tag.
	 * @param string $name Name.
	 * @return string
	 */
	private static function value( $tag, $name ) {
		return preg_match( '~(?:^|\s)' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i', $tag, $m ) ? trim( html_entity_decode( end( $m ), ENT_QUOTES, 'UTF-8' ) ) : '';
	}

	/**
	 * The text of a CSS file of this website, from the disk.
	 *
	 * @param string $url  Address.
	 * @param int    $room So many bytes can still be read.
	 * @return string|null Null = it cannot be read.
	 */
	private static function file( $url, $room ) {
		$url = WP_Http::make_absolute_url( $url, home_url( '/' ) );
		if ( preg_match( self::FONTS, $url ) ) {
			return '';
		}
		$file = self::on_disk( $url );
		$text = '' !== $file && $room > 0 ? GuardNgin_Sight::text( $file, $room ) : '';
		return '' === $text || strlen( $text ) >= $room ? null : $text;
	}

	/**
	 * Where is a file of this website?
	 *
	 * @param string $url Address.
	 * @return string Path, empty = not known.
	 */
	public static function on_disk( $url ) {
		$bare = static function ( $url ) {
			return preg_replace( '~^(?:https?:)?//(?:www\.)?~i', '', $url );
		};
		$url  = $bare( rawurldecode( preg_replace( '~[?#].*$~s', '', $url ) ) );
		foreach ( array( array( plugins_url(), WP_PLUGIN_DIR ), array( content_url(), WP_CONTENT_DIR ), array( includes_url(), ABSPATH . WPINC ) ) as $one ) {
			$from = trailingslashit( $bare( $one[0] ) );
			if ( 0 === strpos( $url, $from ) ) {
				$rest = substr( $url, strlen( $from ) );
				return preg_match( '~\.(?:css|js)$~i', $rest ) && false === strpos( $rest, '..' ) ? $one[1] . '/' . $rest : '';
			}
		}
		return '';
	}

	/**
	 * The rules with a width or a height.
	 *
	 * @param string $css   CSS.
	 * @param string $media For which screens all of it is.
	 * @return array|null Each: 0 selector, 1 name => array( value, is it "important"? ), 2 does a phone follow it? Null = it cannot be read.
	 */
	public static function rules( $css, $media = '' ) {
		$css = preg_replace( '~/\*.*?\*/~s', '', $css );
		if ( null === $css || preg_match( '~@import\b(?![^;]*//fonts\.(?:googleapis\.com|bunny\.net)/)~i', $css ) ) {
			return null; // It brings a file that nobody has read.
		}
		// A bracket in a text is no bracket.
		$css = preg_replace_callback(
			'~url\(\s*(?:"[^"]*"|\'[^\']*\'|[^"\'\s)][^)]*)\s*\)|"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'~s',
			static function ( $m ) {
				return preg_match( '~[{};]~', $m[0] ) ? 'x' : $m[0];
			},
			$css
		);
		if ( null === $css ) {
			return null;
		}
		$out   = array();
		$stack = array( self::applies( $media ) );
		$long  = strlen( $css );
		for ( $at = 0; $at < $long; $at++ ) {
			$n    = strcspn( $css, '{}', $at );
			$head = substr( $css, $at, $n );
			$at  += $n;
			if ( $at >= $long ) {
				break;
			}
			if ( '}' === $css[ $at ] ) {
				count( $stack ) > 1 && array_pop( $stack );
				continue;
			}
			$head = trim( false === strrpos( $head, ';' ) ? $head : substr( $head, strrpos( $head, ';' ) + 1 ) );
			$is   = end( $stack );
			if ( '' !== $head && '@' === $head[0] ) {
				// null = nothing in it is a rule for a part of the page, such as a font or an animation.
				$stack[] = null === $is || ! preg_match( '~^@(media|supports)\b(.*)~is', $head, $m ) ? null : ( $is && ( 'media' !== strtolower( $m[1] ) || self::applies( $m[2] ) ) );
				continue;
			}
			$n    = strcspn( $css, '{}', $at + 1 );
			$body = substr( $css, $at + 1, $n );
			$at  += $n + 1;
			if ( $at < $long && '{' === $css[ $at ] ) {
				$stack[] = null; // Rules in a rule: too new to be judged here.
				$stack[] = null;
				continue;
			}
			if ( null === $is || ! preg_match_all( '~(?:^|;)\s*(width|height|max-height)\s*:\s*([^;!]+)(!\s*important)?~i', $body, $all, PREG_SET_ORDER ) ) {
				continue;
			}
			$say = array();
			foreach ( $all as $m ) {
				$say[ strtolower( $m[1] ) ] = array( strtolower( trim( $m[2] ) ), ! empty( $m[3] ) );
			}
			foreach ( preg_split( '~,(?![^(]*\))~', $head ) as $one ) {
				$out[] = array( self::same( $one ), $say, $is );
			}
		}
		return $out;
	}

	/**
	 * A selector, written in one way.
	 *
	 * @param string $selector Selector.
	 * @return string
	 */
	private static function same( $selector ) {
		return preg_replace( array( '~\s*([>+\~])\s*~', '~\s+~', '~["\']~' ), array( '$1', ' ', '' ), trim( $selector ) );
	}

	/**
	 * Does a phone that is held upright follow this?
	 *
	 * @param string $media Such as "only screen and (max-width: 768px)".
	 * @return bool
	 */
	public static function applies( $media ) {
		$media = strtolower( trim( $media ) );
		if ( '' === $media ) {
			return true;
		}
		foreach ( explode( ',', $media ) as $one ) {
			$is = ! preg_match( '~\b(?:print|speech|not)\b|landscape|prefers-|hover\s*:\s*hover|pointer\s*:\s*fine~', $one );
			preg_match_all( '~(min|max)-width\s*:\s*([\d.]+)\s*(px|r?em)~', $one, $all, PREG_SET_ORDER );
			preg_match_all( '~width\s*([<>])=?\s*([\d.]+)\s*(px|r?em)~', $one, $new, PREG_SET_ORDER );
			foreach ( array_merge( $all, $new ) as $m ) {
				$px = (float) $m[2] * ( 'px' === $m[3] ? 1 : 16 );
				$is = $is && ( in_array( $m[1], array( 'min', '>' ), true ) ? self::PHONE >= $px : self::PHONE <= $px );
			}
			if ( $is ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The classes and names of a page.
	 *
	 * @param string $html Page.
	 * @return array .class or #name => true.
	 */
	private static function names( $html ) {
		$out = array();
		preg_match_all( '~\s(class|id)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~i', $html, $all, PREG_SET_ORDER );
		foreach ( $all as $m ) {
			foreach ( preg_split( '~\s+~', end( $m ), -1, PREG_SPLIT_NO_EMPTY ) as $one ) {
				$out[ ( 'id' === strtolower( $m[1] ) ? '#' : '.' ) . $one ] = true;
			}
		}
		return $out;
	}

	/**
	 * Can this selector mean something on the page?
	 *
	 * @param string $selector Selector.
	 * @param array  $names    See names().
	 * @return bool
	 */
	private static function is_here( $selector, $names ) {
		preg_match_all( '~[.#][\w-]+~', preg_replace( '~:not\([^)]*\)|\[[^\]]*\]~', '', $selector ), $m );
		return ! array_diff_key( array_flip( $m[0] ), $names );
	}

	/**
	 * The width that a phone gets for each selector.
	 *
	 * @param array $rules See rules().
	 * @return array Selector => value, false = only other screens get one.
	 */
	private static function widths( $rules ) {
		$out  = array();
		$hard = array();
		foreach ( $rules as $r ) {
			list( $name, $say, $is ) = $r;
			if ( ! isset( $say['width'] ) ) {
				continue;
			}
			if ( ! $is ) {
				$out += array( $name => false );
			} elseif ( empty( $hard[ $name ] ) || $say['width'][1] ) {
				$out[ $name ]  = $say['width'][0];
				$hard[ $name ] = $say['width'][1];
			}
		}
		return $out;
	}

	/**
	 * Parts of a page that the critical CSS makes narrow on a phone, and the design itself does not.
	 *
	 * @param string $html Page as a phone gets it.
	 * @return array|null parts = selector => array( width in the critical CSS, width in the design, empty = only for larger screens ), whole = could
	 *                    all CSS be read? No part is no proof that all is well. Null = the page has no critical CSS.
	 */
	public static function narrow( $html ) {
		$css = self::read( $html );
		if ( ! $css['first'] && false === strpos( $html, 'rocket-critical-css' ) ) {
			return null;
		}
		$out    = array();
		$design = $css['whole'] ? self::widths( $css['rules'] ) : array(); // With a file that is not known, the last word is not known.
		$names  = self::names( $html );
		foreach ( $design ? self::widths( $css['first'] ) : array() as $selector => $has ) {
			$n = self::percent( $has );
			if ( ! $n || $n >= 100 || ! isset( $design[ $selector ] ) || ! self::is_here( $selector, $names ) ) {
				continue;
			}
			$want = $design[ $selector ];
			if ( false === $want || 'auto' === $want || self::percent( $want ) > $n ) {
				$out[ $selector ] = array( $has, (string) $want );
			}
		}
		return array( 'parts' => $out, 'whole' => $css['whole'] );
	}

	/**
	 * A width in percent.
	 *
	 * @param string|false $value Value.
	 * @return float 0 = it is none.
	 */
	private static function percent( $value ) {
		return preg_match( '~^(\d*\.?\d+)%$~', (string) $value, $m ) ? (float) $m[1] : 0;
	}

	/**
	 * Would an image change its shape when its width and height stand in the code? That happens when the design gives it a height and no width, or
	 * when it does not say that the height follows the width.
	 *
	 * @param string $html Page.
	 * @return string Empty = no image without a size does, else the reason.
	 */
	public static function pressed( $html ) {
		$clean = preg_replace( '~<!--.*?-->|<noscript\b.*?</noscript>|<script\b.*?</script>|<picture\b.*?</picture>~is', '', $html );
		if ( null === $clean || false === preg_match_all( '~<img\b([^>]*)>~i', $clean, $m ) ) {
			return 'GuardNgin could not read the page'; // PHP gives up on a page that is too much for it. That is not "no image".
		}
		$images = array();
		foreach ( $m[1] as $tag ) {
			if ( ( '' === self::value( $tag, 'width' ) || '' === self::value( $tag, 'height' ) ) && ! preg_match( '~\sdata-no-image-dimensions~', $tag ) ) {
				$images[] = $tag;
			}
		}
		if ( ! $images ) {
			return '';
		}
		$css = self::read( $html );
		if ( ! $css['whole'] ) {
			return 'GuardNgin could not read all CSS files of the page';
		}
		$free  = false;
		$tall  = array();
		$names = self::names( $html );
		foreach ( $css['rules'] as $r ) {
			list( $selector, $say, $phone ) = $r;
			if ( $phone && isset( $say['height'] ) && 'auto' === $say['height'][0] && preg_match( '~^(?:(?:html|body) )*img$~i', $selector ) ) {
				$free = true;
			}
			$high = ( isset( $say['height'] ) ? $say['height'][0] . ' ' : '' ) . ( isset( $say['max-height'] ) ? $say['max-height'][0] : '' );
			if ( ! isset( $say['width'] ) && preg_match( '~\d~', $high ) && self::is_here( $selector, $names ) ) {
				$tall[] = $selector;
			}
		}
		if ( ! $free ) {
			return 'the design does not say that the height of an image follows its width';
		}
		foreach ( $images as $tag ) {
			$style = self::value( $tag, 'style' );
			if ( preg_match( '~(?:^|;|\s|max-)height\s*:\s*[\d.]~i', $style ) && ! preg_match( '~(?:^|;|\s)width\s*:~i', $style ) ) {
				return 'the design gives an image a height and no width';
			}
			foreach ( $tall as $selector ) {
				if ( self::means( $selector, $tag ) ) {
					return 'the design gives an image a height and no width';
				}
			}
		}
		return '';
	}

	/**
	 * Does the end of a selector fit this image?
	 *
	 * @param string $selector Selector.
	 * @param string $tag      Inside of the tag.
	 * @return bool
	 */
	private static function means( $selector, $tag ) {
		$end = preg_replace( '~::?[\w-]+(?:\([^)]*\))?|\[[^\]]*\]~', '', $selector );
		if ( ! preg_match( '~(?:^|[ >+\~])([\w*-]*)((?:[.#][\w-]+)*)$~', $end, $m ) || ( '' === $m[1] && '' === $m[2] ) || ! in_array( strtolower( $m[1] ), array( '', '*', 'img' ), true ) ) {
			return false;
		}
		preg_match_all( '~[.#][\w-]+~', $m[2], $all );
		return ! array_diff_key( array_flip( $all[0] ), self::names( ' ' . $tag ) );
	}
}
