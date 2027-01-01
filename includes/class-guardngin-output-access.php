<?php
/**
 * Small repairs for people who see or hear a page in another way. Nobody else notices a difference.
 *
 * zoom  = two fingers can make the page larger. Divi and other themes forbid it in the line "viewport".
 * main  = a screen reader can jump to the content: the part with the content is called "main".
 * names = a button or a link that shows only an image or an icon has a name.
 *
 * The page is only read, and the few places that change are written into the original. So not one other character changes. A page
 * that cannot be read for sure goes out as it came. GuardNgin_Output calls this when the switch is on.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Output_Access
 */
class GuardNgin_Output_Access {

	/** The id of the small script, and a word in it. WP Rocket finds the script by them, see GuardNgin_Output::init(). */
	const ID   = 'guardngin-zoom';
	const WORD = 'guardngin_zoom';

	/**
	 * An iPhone makes the page larger by itself when somebody taps a field with small letters, unless the line "viewport" forbids it.
	 * For two fingers it does not ask that line. So iPhone and iPad get the line back as it was. An iPad says that it is a Mac.
	 */
	const SCRIPT = '<script id="guardngin-zoom" data-cfasync="false" data-no-optimize="1">!function(n,d,guardngin_zoom){if(/iP(hone|ad|od)/.test(n.userAgent)||/Macintosh/.test(n.userAgent)&&n.maxTouchPoints>1){d=d.querySelectorAll("meta[name=viewport]");if(d.length)d[d.length-1].content=guardngin_zoom}}(navigator,document,%s)</script>';

	/** The rest of a tag, as a browser reads it: only a quote behind "=" holds a ">". */
	const REST = '(?:[^>=]++|=\s*+(?:"[^"]*+"|\'[^\']*+\')?+)*+>';

	/** Networks: what stands at the end of the host, and the name. */
	const NETWORKS = array(
		'facebook\.com|fb\.com|fb\.me'                     => 'Facebook',
		'instagram\.com'                                   => 'Instagram',
		'tiktok\.com'                                      => 'TikTok',
		'youtube\.com|youtu\.be'                           => 'YouTube',
		'linkedin\.com|lnkd\.in'                           => 'LinkedIn',
		'x\.com|twitter\.com'                              => 'X',
		'whatsapp\.com|wa\.me'                             => 'WhatsApp',
		'shopee\.(?:com?\.)?[a-z]{2}|shopee\.com|shope\.ee' => 'Shopee',
		'lazada\.(?:com?\.)?[a-z]{2}|lazada\.com'          => 'Lazada',
	);

	/** Buttons of Divi without a word in them: what stands in their tag, and the name. */
	const BUTTONS = array(
		'et_pb_menu__search-button'       => 'Search',
		'searchsubmit_header'             => 'Search',
		'et_pb_menu__close-search-button' => 'Close search',
	);

	/**
	 * Change a page.
	 *
	 * @param string $html Page.
	 * @param bool   $zoom Also the line "viewport".
	 * @return string
	 */
	public static function change( $html, $zoom = true ) {
		$edits = self::edits( $html, $zoom );
		ksort( $edits );
		$out  = '';
		$from = 0;
		foreach ( $edits as $at => $e ) {
			$out .= substr( $html, $from, $at - $from ) . $e[1];
			$from = $at + $e[0];
		}
		return $edits ? $out . substr( $html, $from ) : $html;
	}

	/**
	 * Does the website let a small script in the page work? A rule in its answer, "Content-Security-Policy", can forbid it.
	 *
	 * @param string $rule The rule, or several with a comma between them.
	 * @return bool
	 */
	public static function may( $rule ) {
		foreach ( preg_split( '~[;,]~', strtolower( $rule ) ) as $part ) {
			if ( preg_match( '~^\s*(?:default-src|script-src|script-src-elem)(?:\s|$)~', $part ) && ( false === strpos( $part, "'unsafe-inline'" ) || preg_match( "~'(?:nonce|sha\\d+)-|'strict-dynamic'~", $part ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The places that change.
	 *
	 * @param string $html Page.
	 * @param bool   $zoom Also the line "viewport".
	 * @return array Place => number of characters that go, text that comes, and which repair it is.
	 */
	public static function edits( $html, $zoom = true ) {
		$tags = GuardNgin_Output::is_page( $html ) ? self::tags( $html ) : array();
		$page = isset( $tags['html'] ) ? self::attributes( $tags['html'][0][0] ) : array();
		// A page for AMP may have no script of its own.
		if ( ! $tags || isset( $page['amp'] ) || isset( $page['⚡'] ) ) {
			return array();
		}
		$english = isset( $page['lang'] ) && preg_match( '~^en\b~i', $page['lang'][0] );
		return ( $zoom && isset( $tags['meta'] ) ? self::zoom( $html, $tags['meta'] ) : array() )
			+ ( isset( $tags['div'] ) ? self::main( $html, $tags['div'] ) : array() )
			+ ( isset( $tags['a'] ) ? self::links( $html, $tags['a'] ) : array() )
			+ ( $english && isset( $tags['button'] ) ? self::buttons( $html, $tags['button'] ) : array() )
			+ ( $english && isset( $tags['span'] ) ? self::sums( $html, $tags['span'] ) : array() );
	}

	/**
	 * The tags that can change. Nothing in a comment, a script or a text that a visitor reads or sends counts.
	 *
	 * @param string $html Page.
	 * @return array Name of the tag => list of tag and place. Empty = the page could not be read.
	 */
	private static function tags( $html ) {
		$rest = self::REST;
		$raw  = 'script|style|textarea|template|xmp|noscript|title|iframe|pre|code';
		$n    = preg_match_all(
			"~(?:<!--(?:[^-]++|-(?!->))*+-->|<($raw)\b$rest(?:[^<]++|<(?!/\\1\s*>))*+</\\1\s*>)(*SKIP)(*F)"
			// One of these without its end.
			. '|<(?:!--|(?:script|style|textarea|template|xmp)\b)'
			. "|<(?:html|meta|button)(?=[\s/>])$rest"
			. "|<a\s(?=[^>]*\b(?:fb\.|facebook|instagram|tiktok|youtu|linkedin|lnkd|twitter|x\.com|whatsapp|wa\.me|shope|lazada))$rest"
			. "|<div\s(?=[^>]*\bid\s*=\s*[\"']?main-content\b)$rest"
			. "|<span\s(?=[^>]*\bet_pb_contact_captcha_question\b)$rest"
			. "|</?[a-z]$rest(*SKIP)(*F)~i",
			$html,
			$m,
			PREG_OFFSET_CAPTURE
		);
		$out = array();
		foreach ( $n ? $m[0] : array() as $tag ) {
			if ( ! preg_match( '~^<(html|meta|button|a|div|span)\b~i', $tag[0], $name ) ) {
				return array();
			}
			$out[ strtolower( $name[1] ) ][] = $tag;
		}
		return $out;
	}

	/**
	 * What stands in a tag. The first one of a name counts, as in a browser.
	 *
	 * @param string $tag Tag.
	 * @return array Name => value, place of the value in the tag.
	 */
	private static function attributes( $tag ) {
		preg_match_all( '~[\s/]([^\s=/>"\']++)(?:\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s>"\']++)))?~', $tag, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		$out = array();
		foreach ( $m as $a ) {
			$out += array( strtolower( $a[1][0] ) => isset( $a[2] ) ? end( $a ) : array( '', 0 ) );
		}
		return $out;
	}

	/**
	 * Has this tag a name for a screen reader, or does it hide from it?
	 *
	 * @param array $a What stands in the tag.
	 * @return bool
	 */
	private static function is_named( $a ) {
		return isset( $a['aria-label'] ) || isset( $a['aria-labelledby'] ) || ( isset( $a['title'] ) && '' !== trim( $a['title'][0] ) ) || isset( $a['aria-hidden'] ) || isset( $a['role'] ) || isset( $a['tabindex'] );
	}

	/**
	 * Two fingers can make the page larger.
	 *
	 * On a phone, a page that is wider than the screen could not be made smaller before. That stays so: else everything that is fixed to
	 * the screen, such as a menu, gets as wide as the page.
	 *
	 * @param string $html Page.
	 * @param array  $tags All lines "meta".
	 * @return array See edits().
	 */
	private static function zoom( $html, $tags ) {
		$out  = array();
		$last = null;
		foreach ( $tags as $tag ) {
			$a = self::attributes( $tag[0] );
			if ( isset( $a['name'], $a['content'] ) && 'viewport' === strtolower( $a['name'][0] ) ) {
				$last = null;
				$new  = 'viewport' === $a['name'][0] ? self::free( $a['content'][0] ) : null;
				if ( null !== $new ) {
					$out[ $tag[1] + $a['content'][1] ] = array( strlen( $a['content'][0] ), $new, 'zoom' );
					$last                              = array( $tag[1] + strlen( $tag[0] ), $a['content'][0] );
				}
			}
		}
		// The last line is the one that counts.
		return $last && false === stripos( $html, 'content-security-policy' ) ? $out + array( $last[0] => array( 0, sprintf( self::SCRIPT, wp_json_encode( $last[1] ) ), 'script' ) ) : array();
	}

	/**
	 * A line "viewport" without what forbids to make the page larger.
	 *
	 * @param string $line What stands in it.
	 * @return string|null Null = nothing to do, or not clear.
	 */
	private static function free( $line ) {
		$pair = '([a-z-]+)[ ]*=[ ]*([a-z0-9.+-]+)';
		if ( ! preg_match( "~^[ ]*{$pair}(?:[ ,;]+{$pair})*[ ,;]*$~i", $line ) || ! preg_match_all( "~$pair~i", $line, $m ) ) {
			return null;
		}
		$is  = array_combine( array_map( 'strtolower', $m[1] ), $m[2] );
		$has = static function ( $name ) use ( $is ) {
			return isset( $is[ $name ] ) && is_numeric( $is[ $name ] );
		};
		// Every other word means "no", see the standard of CSS for this line.
		$locked = isset( $is['user-scalable'] ) && ! preg_match( '~^(?:yes|device-(?:width|height)|[+-]?[1-9][0-9]*(?:\.[0-9]*)?)$~i', $is['user-scalable'] );
		$small  = $has( 'maximum-scale' ) && $is['maximum-scale'] < 5;
		if ( count( $is ) !== count( $m[1] ) || ( ! $locked && ! $small ) ) {
			return null;
		}
		$start = $has( 'initial-scale' ) ? $is['initial-scale'] : ( ! isset( $is['initial-scale'] ) && isset( $is['width'] ) && 'device-width' === strtolower( $is['width'] ) ? '1' : '' );
		if ( '' === $start || $start <= 0 || ( $small && $is['maximum-scale'] < $start ) || ( $locked && isset( $is['minimum-scale'] ) && ( ! $has( 'minimum-scale' ) || (float) $is['minimum-scale'] !== (float) $start ) ) ) {
			return null;
		}
		foreach ( array( 'user-scalable' => $locked, 'maximum-scale' => $small ) as $name => $goes ) {
			// The first one goes with what stands behind it, all others with what stands before.
			$line = $goes ? preg_replace( "~[ ,;]+{$name}[ ]*=[ ]*[a-z0-9.+-]+|^[ ]*{$name}[ ]*=[ ]*[a-z0-9.+-]+[ ,;]*~i", '', $line ) : $line;
		}
		if ( $locked && ! isset( $is['minimum-scale'] ) ) {
			$line = rtrim( $line, ' ,;' );
			$line = ( '' === $line ? '' : $line . ', ' ) . 'minimum-scale=' . $start;
		}
		return $line;
	}

	/**
	 * The part with the content. The theme calls it so itself: <div id="main-content">.
	 *
	 * @param string $html Page.
	 * @param array  $tags The one.
	 * @return array See edits().
	 */
	private static function main( $html, $tags ) {
		// Also one in a script or a style counts here: something looks for it, or makes one.
		if ( 1 !== preg_match_all( '~\sid\s*=\s*["\']?\s*main-content(?=["\'\s/>])~i', $html ) || preg_match( '~<main\b|(?<![\w-])role\s*[\~|^*$]?=\s*\\\\?["\']?\s*(?:[\w-]+\s+)*main(?![\w-])~i', $html ) ) {
			return array();
		}
		$a = self::attributes( $tags[0][0] );
		return isset( $a['id'] ) && 'main-content' === $a['id'][0] && ! isset( $a['role'] ) && ! isset( $a['aria-hidden'] ) ? array( $tags[0][1] + 4 => array( 0, ' role="main"', 'main' ) ) : array();
	}

	/**
	 * Links to a known network that show only an image or an icon.
	 *
	 * @param string $html Page.
	 * @param array  $tags Links.
	 * @return array See edits().
	 */
	private static function links( $html, $tags ) {
		$out = array();
		foreach ( $tags as $tag ) {
			$a    = self::attributes( $tag[0] );
			$name = isset( $a['href'] ) && ! self::is_named( $a ) ? self::network( $a['href'][0] ) : '';
			$from = $tag[1] + strlen( $tag[0] );
			$in   = '' === $name ? '' : substr( $html, $from, 20000 );
			$end  = stripos( $in, '</a' );
			if ( false === $end ) {
				continue;
			}
			$in = substr( $in, 0, $end );
			// The icons in the header of Divi have the name in them, but nobody sees or hears it: its style hides it.
			$divi = isset( $a['class'] ) && 'icon' === $a['class'][0] && preg_match( '~^\s*<span>[^<]*</span>\s*$~i', $in ) && preg_match( '~<li class="et-social-icon et-social-[\w-]+">\s*$~i', substr( $html, max( 0, $tag[1] - 120 ), min( 120, $tag[1] ) ) );
			if ( $divi || self::is_empty( $in ) ) {
				$out[ $tag[1] + 2 ] = array( 0, ' aria-label="' . $name . '"', 'link' );
			}
		}
		return $out;
	}

	/**
	 * The network of an address.
	 *
	 * @param string $url Address as it stands in the page.
	 * @return string Name, or nothing.
	 */
	private static function network( $url ) {
		if ( preg_match( '~^\s*whatsapp:~i', $url ) ) {
			return 'WhatsApp';
		}
		if ( ! preg_match( '~^\s*(?:https?:)?//([a-z0-9.-]+)(?=[:/?\#\s]|&|$)~i', $url, $m ) ) {
			return '';
		}
		foreach ( self::NETWORKS as $host => $name ) {
			if ( preg_match( "~(?:^|\.)(?:$host)$~i", $m[1] ) ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * Is there nothing that a screen reader can read? An image with a text, or a text that only screen readers get, is a name.
	 *
	 * @param string $in What stands in a link or a button.
	 * @return bool
	 */
	private static function is_empty( $in ) {
		$in = preg_replace(
			array(
				'~<!--.*?-->|<style\b.*?</style\s*>~is',
				// An icon of Divi is a letter in a font of its own.
				'~<(span|i)\s[^>]*\bclass="[^"]*\bet-pb-icon\b[^>]*>[^<]*</\1>~i',
				'~\s(?:alt|title|aria-label)\s*=\s*(?:"\s*"|\'\s*\')~i',
			),
			array( '', '<i>', '' ),
			$in
		);
		if ( null === $in || preg_match( '~<(?:a|input|button|select|textarea|iframe|object|embed|video|audio|script|math)\b|\s(?:alt|title|aria-label|aria-labelledby)\s*=~i', $in ) ) {
			return false;
		}
		// Letters that a font may use for its icons have no meaning.
		return '' === preg_replace( '~[\s\x{A0}\x{AD}\x{200B}-\x{200F}\x{2060}\x{FE0E}\x{FE0F}\x{FEFF}\x{E000}-\x{F8FF}\x{F0000}-\x{10FFFF}]+~u', '', html_entity_decode( wp_strip_all_tags( $in ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * The buttons of the search of Divi.
	 *
	 * @param string $html Page.
	 * @param array  $tags All buttons.
	 * @return array See edits().
	 */
	private static function buttons( $html, $tags ) {
		$out = array();
		foreach ( $tags as $tag ) {
			$a = self::attributes( $tag[0] );
			foreach ( preg_split( '~\s+~', ( isset( $a['class'] ) ? $a['class'][0] : '' ) . ' ' . ( isset( $a['id'] ) ? $a['id'][0] : '' ) ) as $word ) {
				$from = $tag[1] + strlen( $tag[0] );
				if ( isset( self::BUTTONS[ $word ] ) && ! self::is_named( $a ) && preg_match( '~\G\s*</button~i', $html, $m, 0, $from ) ) {
					$out[ $tag[1] + 7 ] = array( 0, ' aria-label="' . self::BUTTONS[ $word ] . '"', 'button' );
				}
			}
		}
		return $out;
	}

	/**
	 * The sum in a form of Divi: "3 + 7 =" stands beside the field. The field points at it, because Divi writes new numbers there after a
	 * wrong answer.
	 *
	 * @param string $html Page.
	 * @param array  $tags All of these questions.
	 * @return array See edits().
	 */
	private static function sums( $html, $tags ) {
		$out = array();
		$n   = 0;
		foreach ( $tags as $tag ) {
			if ( ! preg_match( '~\G[0-9\s+]+</span>\s*=\s*(<input\s' . self::REST . ')~i', $html, $m, PREG_OFFSET_CAPTURE, $tag[1] + strlen( $tag[0] ) ) ) {
				continue;
			}
			$a     = self::attributes( $tag[0] );
			$field = self::attributes( $m[1][0] );
			if ( self::is_named( $field ) || isset( $field['placeholder'] ) || ! isset( $field['class'] ) || ! preg_match( '~\bet_pb_contact_captcha\b~', $field['class'][0] )
				|| ( isset( $field['id'] ) && preg_match( '~<label\b[^>]*\sfor\s*=\s*["\']?' . preg_quote( $field['id'][0], '~' ) . '["\'\s>]~i', $html ) ) ) {
				continue;
			}
			$id = isset( $a['id'] ) ? $a['id'][0] : '';
			if ( isset( $a['id'] ) ? ! preg_match( '~^[\w-]+$~', $id ) : false ) {
				continue;
			}
			if ( '' === $id ) {
				do {
					$id = 'guardngin-sum-' . ( ++$n );
				} while ( false !== strpos( $html, $id . '"' ) );
				$out[ $tag[1] + 5 ] = array( 0, ' id="' . $id . '"', 'id' );
			}
			$out[ $m[1][1] + 6 ] = array( 0, ' aria-labelledby="' . $id . '"', 'sum' );
		}
		return $out;
	}
}
