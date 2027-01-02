<?php
/**
 * A page of the website as a visitor sees it, for the check of what the law asks for: its text, its footer, its links, its
 * forms, what follows the visitor, and in which language it is. It knows nothing about a country.
 *
 * It works only with the text that it gets. In doubt it says less: a page that it cannot take apart is null, never an empty one.
 * Broken HTML must not cost minutes: every loop goes forward only, and there is a limit for everything that can come many times.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Law_Page
 */
class GuardNgin_Law_Page {

	/** So many letters beside a form still belong to it. */
	const NEAR = 300;

	/** The most links and forms that are looked at: the first ones and the last ones of a page. And the most letters of a text, the same way. */
	const LINKS = 2000;
	const FORMS = 60;
	const LONG  = 300000;

	/** Words that speak about privacy, in a text or in the address of a link. */
	const PRIVACY = '~privacy|privasi|personal data|data peribadi|maklumat peribadi|\bpdpa\b|data protection|perlindungan data|隐私|私隐|隱私|私隱|个人资料|個人資料|个人数据|个人信息~iu';

	/** Services that follow a visitor: name => how it looks in the page, how a privacy policy names it. */
	const TRACKERS = array(
		'Google Analytics'   => array( '~googletagmanager\.com/gtag/js\?id=G-|google-analytics\.com/|[\'"](?:G-[A-Z0-9]{6,}|UA-\d{4,}-\d+)[\'"]~', '~google\W{0,3}(?:universal )?analy?ti[ck]s?|google[^.\n]{0,60}analytic|analytics?[^.\n]{0,40}google|谷歌[^。\n]{0,10}分析|google[^。\n]{0,10}分析~iu' ),
		'Google Ads'         => array( '~googletagmanager\.com/gtag/js\?id=AW-|googleadservices\.com|googlesyndication\.com|[\'"]AW-\d{6,}~', '~google\W{0,3}ad(?:s|words|sense|vertis)|google[^.\n]{0,60}(?:advert|iklan|广告)|double ?click~iu' ),
		'Google Tag Manager' => array( '~googletagmanager\.com/(?:gtm\.js|ns\.html)|[\'"]GTM-[A-Z0-9]{4,}[\'"]~', '~google|谷歌~iu' ),
		'Meta Pixel'         => array( '~connect\.facebook\.net/[^"\']{0,100}fbevents\.js|\bfbq\(\s*[\'"]init|facebook\.com/tr\?~', '~facebook|\bmeta\b(?![ -]?(?:data|tags?|description|information))|instagram|脸书|臉書|面子书~iu' ),
		'TikTok'             => array( '~analytics\.tiktok\.com|\bttq\.(?:load|page)\b~', '~tik ?tok|抖音~iu' ),
		'LinkedIn'           => array( '~snap\.licdn\.com|_linkedin_partner_id|px\.ads\.linkedin\.com~', '~linked ?in|领英~iu' ),
		'Microsoft Clarity'  => array( '~clarity\.ms/~', '~(?-i:\bClarity\b)|microsoft(?! ?(?:ads|advertis\w*|bing|edge|internet|windows))|微软~iu' ),
		'Microsoft Ads'      => array( '~bat\.bing\.com~', '~microsoft|\bbing\b|微软~iu' ),
		'Hotjar'             => array( '~static\.hotjar\.com|\bhjid\b~', '~hotjar~iu' ),
		'X (Twitter)'        => array( '~static\.ads-twitter\.com|\btwq\(~', '~twitter|\bX (?:Corp|Ads|Pixel)|推特~iu' ),
		'Pinterest'          => array( '~s\.pinimg\.com/ct/|\bpintrk\(~', '~pinterest~iu' ),
	);

	/** Forms by the plugin that makes them: name => how the form or what is around it looks. The first one that fits. */
	const MAKERS = array(
		'Contact Form 7'  => '~wpcf7~',
		'Divi newsletter' => '~et_pb_newsletter|et_pb_signup|et_bloom~',
		'Divi'            => '~et_pb_contact~',
		'WPForms'         => '~wpforms~',
		'Elementor'       => '~elementor-form~',
		'Gravity Forms'   => '~gform~',
		'Mailchimp'       => '~mc4wp|list-manage\.com|mc-embedded~',
		'MailPoet'        => '~mailpoet~',
		'Newsletter'      => '~newsletter|subscribe~i',
	);

	/** Forms that are not for an enquiry: search, login, comments, cart. */
	const NOT = '~role=["\']search|class=["\'][^"\']*(?:search|commentform|comment-form|woocommerce-(?:cart|checkout|form-login|form-register|ordering|form-coupon)|\bcart\b|variations_form|post-password)|id=["\'](?:commentform|searchform|loginform)|action=["\'][^"\']*(?:wp-login|wp-comments-post|/cart|/checkout)~i';

	/** A button to buy. */
	const BUY = '~single_add_to_cart_button|\badd_to_cart_button\b|name=["\']add-to-cart["\']~';

	/** Common words of a language that the others do not have. */
	const COMMON = array(
		'en' => 'the|and|of|to|your|we|our|is|that|for|with|you|or|by|may|will|this|are|any|from',
		'ms' => 'dan|yang|untuk|dengan|atau|kami|anda|adalah|ini|kepada|dalam|oleh|akan|boleh|tidak|daripada|maklumat|peribadi|bagi|jika|kerana|sebagai|pada',
	);

	/**
	 * Take a page apart.
	 *
	 * @param string $html Page.
	 * @return array|null text, foot (text of the footer), main (text without it), found (is there a real footer), pictures (in the
	 *                    footer), links (href, text, foot), forms, trackers, frames (forms of other services), others (the same page in
	 *                    other languages), widget (translated in the browser), buy (a button to buy). Null = not possible.
	 */
	public static function read( $html ) {
		$html  = self::utf8( (string) $html );
		$clean = self::silent( $html );
		foreach ( array( 'script', 'style', 'noscript', 'template', 'svg', 'select', 'head' ) as $tag ) {
			$clean = self::without( $clean, $tag );
		}
		$clean = GuardNgin_Attribute::plain( self::tidy( $clean ) ); // All patterns below find an attribute, however it is written.
		$at    = self::foot( $clean );
		$text  = self::ends( self::text( $clean ) );
		if ( null === $text ) {
			return null;
		}
		$foot = null === $at ? self::tail( $text ) : self::ends( self::text( substr( $clean, $at ) ), self::LONG / 10 );
		$end  = null === $at ? strlen( $clean ) : $at;
		$from = preg_match( '~<main\b|\bid=["\'](?:main-content|content|primary)["\']|class=["\'][^"\']*\bentry-content\b~i', substr( $clean, 0, $end ), $m, PREG_OFFSET_CAPTURE ) ? $m[0][1] : 0;
		return array(
			'text'     => $text,
			'foot'     => (string) $foot,
			'main'     => (string) self::ends( self::text( substr( $clean, $from, $end - $from ) ) ),
			'found'    => null !== $at,
			'pictures' => null === $at ? 0 : (int) preg_match_all( '~<img\b|background-image\s*:~i', substr( $clean, $at ) ),
			'links'    => self::links( $clean, $at ),
			'forms'    => self::forms( $clean, $at ),
			'trackers' => self::trackers( $html ),
			'frames'   => array_values( array_unique( self::frames( $html ) ) ),
			'others'   => self::others( GuardNgin_Attribute::plain( self::tidy( $html ) ) ),
			'widget'   => 1 === preg_match( '~gtranslate|google_translate_element|translate\.google\.com/translate_a|weglot~i', $html ),
			'buy'      => 1 === preg_match( self::BUY, $clean ),
		);
	}

	/**
	 * Lane sells: is there a button to buy on this page? For who needs nothing else of it.
	 *
	 * @param string $html Page.
	 * @return bool
	 */
	public static function buys( $html ) {
		$clean = self::silent( (string) $html );
		foreach ( array( 'script', 'style', 'noscript', 'template', 'head' ) as $tag ) {
			$clean = self::without( $clean, $tag );
		}
		return 1 === preg_match( self::BUY, GuardNgin_Attribute::plain( $clean ) );
	}

	/**
	 * Text that every pattern with the letters of all languages can read. A page in an old encoding keeps its simple letters.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function utf8( $text ) {
		return preg_match( '~~u', $text ) ? $text : (string) preg_replace( '~[\x80-\xFF]+~', ' ', $text );
	}

	/**
	 * The first ones and the last ones of a long list.
	 *
	 * @param array $list List.
	 * @param int   $max  This many.
	 * @return array
	 */
	public static function some( $list, $max ) {
		return count( $list ) > $max ? array_merge( array_slice( $list, 0, (int) ( $max / 2 ) ), array_slice( $list, -(int) ( $max / 2 ) ) ) : $list;
	}

	/**
	 * The beginning and the end of a very long text.
	 *
	 * @param string|null $text Text.
	 * @param int         $max  This many letters.
	 * @return string|null
	 */
	private static function ends( $text, $max = self::LONG ) {
		return null === $text || strlen( $text ) <= $max ? $text : self::whole( substr( $text, 0, (int) ( $max / 2 ) ) ) . "\n" . self::whole( substr( $text, -(int) ( $max / 2 ) ) );
	}

	/**
	 * Every tag ends at the next ">", as in a browser: "<p <p <p>" is one tag. One that never ends is left out. All patterns for a tag need
	 * this. Without it each "<p" of a broken page looks for its end again, up to the end of the page.
	 *
	 * @param string $html Page.
	 * @return string
	 */
	private static function tidy( $html ) {
		$out = '';
		$at  = 0;
		$on  = 0;
		while ( false !== ( $from = strpos( $html, '<', $on ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			$next = substr( $html, $from + 1, 1 );
			$on   = $from + 1;
			if ( '/' !== $next && '!' !== $next && ! ctype_alpha( $next ) ) {
				continue; // 3 < 4.
			}
			$end = strpos( $html, '>', $from );
			if ( false === $end ) {
				return $out . substr( $html, $at, $from - $at );
			}
			$out .= substr( $html, $at, $on - $at ) . strtr( substr( $html, $on, $end - $from ), '<', ' ' );
			$at   = $end + 1;
			$on   = $at;
		}
		return $out . substr( $html, $at );
	}

	/**
	 * Where does each tag of a kind begin?
	 *
	 * @param string $low Page after tidy(), in small letters.
	 * @param string $tag Tag.
	 * @return array Places.
	 */
	private static function tags( $low, $tag ) {
		$out = array();
		$on  = 0;
		while ( false !== ( $on = strpos( $low, '<' . $tag, $on ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			$next = substr( $low, $on + strlen( $tag ) + 1, 1 );
			if ( '-' !== $next && ! ctype_alnum( $next ) ) {
				$out[] = $on;
			}
			++$on;
		}
		return $out;
	}

	/**
	 * The page without its comments.
	 *
	 * @param string $html Page.
	 * @return string
	 */
	private static function silent( $html ) {
		$out = '';
		foreach ( explode( '<!--', $html ) as $n => $part ) {
			$end  = $n ? strpos( $part, '-->' ) : false;
			$out .= false === $end ? $part : ' ' . substr( $part, $end + 3 );
		}
		return $out;
	}

	/**
	 * The page without a tag and what is in it. Without a pattern over the whole page: long scripts are too much for one.
	 *
	 * @param string $html Page.
	 * @param string $tag  Tag.
	 * @return string
	 */
	private static function without( $html, $tag ) {
		$low = strtolower( $html );
		$out = '';
		$at  = 0;
		$on  = 0;
		$end = 0;
		while ( false !== ( $from = strpos( $low, '<' . $tag, $on ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			$next = substr( $low, $from + strlen( $tag ) + 1, 1 );
			if ( '-' === $next || ( '' !== $next && ctype_alnum( $next ) ) ) {
				$on = $from + 1; // <header> is not <head>.
				continue;
			}
			$end   = false === $end ? false : strpos( $low, '</' . $tag, $from ); // Once there is none, there is none further on.
			$close = false === $end ? false : strpos( $low, '>', $end );
			$out  .= substr( $html, $at, $from - $at ) . ' ';
			if ( false === $close ) {
				// Never closed. Of a script nothing behind it can be seen, everything else is over with its own tag.
				$close = 'script' === $tag || 'style' === $tag ? strlen( $low ) - 1 : strpos( $low, '>', $from );
			}
			$at = false === $close ? strlen( $low ) : $close + 1;
			$on = $at;
		}
		return $out . substr( $html, $at );
	}

	/**
	 * Where does the footer of the page begin? Not the end of an article or a card, which is called footer too.
	 *
	 * @param string $html Page without scripts.
	 * @return int|null Null = it has none that can be seen.
	 */
	private static function foot( $html ) {
		$low = strtolower( $html );
		// What comes behind the footer of a page is no content any more.
		$last = 0;
		foreach ( array( '<main', '<article', '<h1', '</main>', 'id="main-content"', "id='main-content'" ) as $word ) {
			$last = max( $last, (int) strrpos( $low, $word ) );
		}
		$out = null;
		foreach ( array( 'footer', 'colophon', 'contentinfo' ) as $word ) {
			$on = $last;
			while ( false !== ( $at = strpos( $low, $word, $on ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
				$on   = $at + 1;
				$from = strrpos( substr( $low, max( 0, $at - 2000 ), min( 2000, $at ) ), '<' );
				$from = false === $from ? $last : max( 0, $at - 2000 ) + $from;
				if ( $from <= $last || ( null !== $out && $from >= $out ) ) {
					continue;
				}
				$tag = substr( $low, $from, 4000 );
				$end = strpos( $tag, '>' );
				$tag = substr( $tag, 0, false === $end ? 4000 : $end + 1 );
				if ( strlen( $tag ) > $at - $from && preg_match( '~^<footer\b|\b(?:id|class)=["\'][^"\']*(?:footer|colophon)|\brole=["\']contentinfo~', $tag ) && ! preg_match( '~(?:entry|post|card|comment|article|modal|popup|box|item|quote|table|panel|dialog|header)[\w-]*footer|^<(?:body|html|link|a|li|button|input|img|span|h\d|p)\b~', $tag ) ) {
					$out = $from;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * The end of a page that has no footer with a name.
	 *
	 * @param string $text Text of the page.
	 * @return string
	 */
	private static function tail( $text ) {
		return strlen( $text ) > 1500 ? self::whole( substr( $text, -1500 ) ) : $text;
	}

	/**
	 * A piece of a text without the half letters at its ends.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function whole( $text ) {
		return preg_match( '~~u', $text ) ? $text : (string) preg_replace( array( '~^[\x80-\xBF]{1,3}~', '~[\xC0-\xFF][\x80-\xBF]{0,3}$~' ), '', $text );
	}

	/**
	 * What a person reads: lines without tags, with simple spaces, brackets and dashes.
	 *
	 * @param string $html Part of a page, without scripts.
	 * @return string|null
	 */
	public static function text( $html ) {
		$text = preg_replace( '~<(?:br|hr|/?(?:p|div|li|ul|ol|h\d|tr|table|section|article|footer|header|address|blockquote|form|dt|dd|dl|nav|aside|main|figure|figcaption|label|fieldset|legend|button|summary|details))\b[^>]*>~i', "\n", (string) $html );
		$text = null === $text ? null : preg_replace( '~<[a-z/!][^>]*>~i', ' ', $text );
		return null === $text ? null : self::plain( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Simple spaces, brackets, dashes and digits. An address that Cloudflare hides from robots is an email address for a visitor.
	 *
	 * @param string $text Text.
	 * @return string|null
	 */
	public static function plain( $text ) {
		$text = str_replace(
			array( '（', '）', '：', '－', '，', '．', '０', '１', '２', '３', '４', '５', '６', '７', '８', '９' ),
			array( '(', ')', ':', '-', ', ', '.', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ),
			self::utf8( $text )
		);
		return preg_replace(
			array( '~[\x{200B}-\x{200F}\x{2060}\x{FEFF}\x{00AD}]+~u', '~[\x{2010}-\x{2015}\x{2212}]~u', '~[^\S\n]+~u', '~ ?\n[ \n]*~', '~\[email protected\]~i', '~^\s+|\s+$~' ),
			array( '', '-', ' ', "\n", '(email)@hidden', '' ),
			$text
		);
	}

	/**
	 * Addresses of this page in other languages, as plugins for languages write them.
	 *
	 * @param string $html Whole page.
	 * @return array Language, two letters => address.
	 */
	private static function others( $html ) {
		$out = array();
		preg_match_all( '~<(?:a|link)\b[^>]*\bhreflang=[^>]*>~i', $html, $m );
		foreach ( $m[0] as $tag ) {
			$href = (string) GuardNgin_Attribute::get( $tag, 'href' );
			if ( '' !== $href && preg_match( '~^([a-z]{2})\b~i', (string) GuardNgin_Attribute::get( $tag, 'hreflang' ), $l ) ) {
				$out += array( strtolower( $l[1] ) => $href );
			}
		}
		return $out;
	}

	/**
	 * Links with their words.
	 *
	 * @param string   $html Page without scripts.
	 * @param int|null $foot Where its footer begins.
	 * @return array Each with href, text, foot.
	 */
	private static function links( $html, $foot ) {
		$out = array();
		$low = self::low( $html ); // Once. stripos() of PHP 7.4 copies the whole page every time: 15 seconds for a page of 1.6 MB.
		$end = 0;
		foreach ( self::some( self::tags( $low, 'a' ), self::LINKS ) as $at ) {
			$from = strpos( $low, '>', $at ) + 1;
			$tag  = substr( $html, $at, min( 5000, $from - $at ) );
			$href = GuardNgin_Attribute::get( $tag, 'href' );
			if ( null === $href ) {
				continue;
			}
			// The next "</a", looked for again only when it is behind us.
			$end  = false === $end || $end >= $from ? $end : strpos( $low, '</a', $from );
			$in   = substr( $html, $from, false === $end ? 200 : min( 2000, $end - $from ) );
			$text = trim( (string) self::text( $in ) );
			if ( '' === $text && preg_match( '~\b(?:aria-label|title|alt)=["\']([^"\']+)~i', $tag . ( false === $end ? '' : $in ), $t ) ) {
				$text = $t[1];
			}
			$out[] = array( 'href' => self::whole( substr( $href, 0, 2000 ) ), 'text' => str_replace( "\n", ' ', $text ), 'foot' => null !== $foot && $at >= $foot );
		}
		return $out;
	}

	/**
	 * Forms that ask a visitor for a name, a phone number or an email address.
	 *
	 * @param string   $html Page without scripts.
	 * @param int|null $foot Where its footer begins.
	 * @return array Each with kind, asks, privacy (is there a word about it in the form or beside it), foot, sum (of the form itself), near (sum of
	 *               the text beside it).
	 */
	private static function forms( $html, $foot ) {
		$out  = array();
		$low  = self::low( $html );
		$last = 0;
		foreach ( self::some( self::tags( $low, 'form' ), self::FORMS ) as $from ) {
			// It is over at its end or where the next one begins, because there is no form in a form.
			$ends = array_filter( array( strpos( $low, '</form', $from ), strpos( $low, '<form', $from + 5 ), min( strlen( $low ), $from + self::LONG ) ) );
			$end  = min( $ends );
			$form = substr( $html, $from, $end - $from );
			$tag  = substr( $form, 0, (int) strpos( $form . '>', '>' ) + 1 );
			$asks = self::asks( $form );
			if ( ! $asks || preg_match( self::NOT, $tag ) || preg_match( '~type=["\']?password~i', $form ) ) {
				$last = $end;
				continue;
			}
			$in     = null !== $foot && $from >= $foot;
			$top    = max( $last, $from - 3000, $in ? $foot : 0 ); // Above the footer is another text on every page.
			$before = substr( $html, $top, $from - $top );
			$after  = substr( $html, $end, 3000 );
			$after  = null !== $foot && ! $in ? substr( $after, 0, max( 0, $foot - $end ) ) : $after;
			// The next form has its own words.
			$after = preg_split( '~<form\b|<nav\b|<footer\b~i', $after )[0];
			// A menu, the top of the page and its title are not beside the form.
			$parts  = preg_split( '~</header|</nav|<main\b|<h1\b~i', $before );
			$before = '<' . end( $parts );
			$kind   = '';
			foreach ( self::MAKERS as $name => $looks ) {
				// Around it only the last box: a form can stand under another one.
				if ( preg_match( $looks, $form . substr( $before, -400 ) ) ) {
					$kind = $name;
					break;
				}
			}
			$say   = self::words( $form ) . ' ' . self::whole( substr( self::words( $before ), -self::NEAR ) ) . ' ' . self::whole( substr( self::words( $after ), 0, self::NEAR ) );
			$near  = substr( (string) self::text( $before ), -self::NEAR ) . "\n" . substr( (string) self::text( $after ), 0, self::NEAR );
			$out[] = array(
				'kind'    => $kind ? $kind : 'Another form',
				'asks'    => $asks,
				'privacy' => 1 === preg_match( self::PRIVACY, $say ),
				'foot'    => $in,
				// Without digits: some forms ask a new sum every time (12 + 4).
				'sum'     => md5( implode( ',', $asks ) . preg_replace( '~\d+~', '', (string) self::text( $form ) ) ),
				'near'    => md5( (string) preg_replace( '~\d+~', '', $near ) ),
			);
			$last  = $end;
		}
		return $out;
	}

	/**
	 * What a form says, with the addresses of its links, and without the sentence about Google's own privacy policy.
	 *
	 * @param string $html Part of a page.
	 * @return string
	 */
	private static function words( $html ) {
		$html = preg_replace( '~<a\b[^>]*policies\.google\.com[^>]*>.{0,300}?</a>|<a\b[^>]*hcaptcha\.com[^>]*>.{0,300}?</a>~is', ' ', $html );
		$html = preg_replace( '~<a\b[^>]*\shref=["\']([^"\']*)["\'][^>]*>~i', ' $1 ', (string) $html );
		$text = (string) self::text( substr( (string) $html, (int) strpos( (string) $html . '<', '<' ) ) );
		return (string) preg_replace( '~protected by \w*captcha\b.{0,200}?\bapply\b~is', ' ', $text );
	}

	/**
	 * Which personal data does a form ask for?
	 *
	 * @param string $form HTML of the form.
	 * @return array Some of name, email, phone.
	 */
	private static function asks( $form ) {
		preg_match_all( '~<(?:input|textarea)\b[^>]*>~i', $form, $m );
		$list = '';
		foreach ( $m[0] as $tag ) {
			if ( ! preg_match( '~type=["\']?(?:hidden|submit|button|checkbox|radio|search|file|image|reset)~i', $tag ) ) {
				preg_match_all( '~\b(?:name|type|placeholder|aria-label|id|class|title)=(?:"([^"]*)"|\'([^\']*)\')~i', $tag, $a );
				$list .= "\n" . implode( ' ', array_merge( $a[1], $a[2] ) );
			}
		}
		if ( '' === $list ) {
			return array();
		}
		foreach ( array_slice( explode( '<label', self::low( $form ) ), 1 ) as $label ) {
			$list .= "\n" . substr( $label, (int) strpos( $label, '>' ), min( 500, (int) strpos( $label . '</label', '</label' ) ) );
		}
		$list  = self::utf8( html_entity_decode( $list, ENT_QUOTES, 'UTF-8' ) );
		$out   = array();
		$looks = array(
			'name'  => '~\b(?:your|first|last|full|contact|customer)[-_ ]?name\b|\bnama\b|\bname\b|姓名|名字|姓氏~iu',
			'email' => '~e-?mail|\be-?mel\b|电邮|電郵|邮箱|郵箱|邮件~iu',
			'phone' => '~phone|mobile|\bcontact[-_ ]?(?:no|num(?:ber)?)\b|\btel\b|telefon|whatsapp|\bhp\b|电话|電話|手机|手機|联络号码~iu',
		);
		foreach ( $looks as $what => $look ) {
			if ( preg_match( $look, $list ) ) {
				$out[] = $what;
			}
		}
		return $out;
	}

	/**
	 * Services that follow a visitor. Also in a script that WP Rocket holds back, and in what a browser without scripts gets.
	 *
	 * @param string $html Whole page.
	 * @return array Names.
	 */
	public static function trackers( $html ) {
		$out = array();
		foreach ( self::TRACKERS as $name => $look ) {
			if ( preg_match( $look[0], $html ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Forms of other services inside the page. Nobody can read them from here.
	 *
	 * @param string $html Whole page.
	 * @return array Names.
	 */
	private static function frames( $html ) {
		$out = array();
		foreach ( array( 'Google Forms' => '~docs\.google\.com/forms|forms\.gle/~', 'Microsoft Forms' => '~forms\.(?:office|microsoft)\.com~', 'Jotform' => '~jotform\.(?:com|me)~', 'Typeform' => '~typeform\.com~', 'HubSpot' => '~hsforms\.(?:net|com)~' ) as $name => $look ) {
			if ( preg_match( $look, $html ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * In which languages is this text? A few words of another one, such as the name of a law, do not count.
	 *
	 * @param string $text Text.
	 * @return array Some of en, ms, zh.
	 */
	public static function languages( $text ) {
		$out   = array();
		$words = max( 1, (int) preg_match_all( '~[a-z]{2,}~i', $text ) );
		foreach ( self::COMMON as $code => $list ) {
			$n = (int) preg_match_all( '~\b(?:' . $list . ')\b~i', $text );
			if ( $n >= 10 && $n / $words >= 0.05 ) {
				$out[] = $code;
			}
		}
		if ( preg_match_all( '~\p{Han}~u', $text ) >= 60 ) {
			$out[] = 'zh';
		}
		return $out;
	}

	/**
	 * Small letters. strtolower() of PHP 7.4 can break the letters of other languages.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function low( $text ) {
		return strtr( $text, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );
	}

	/**
	 * A short sum of a text. The year behind the copyright changes by itself, and that is no change.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function sum( $text ) {
		return md5( (string) preg_replace( array( '~(©|\(c\)|copyright|hak ?cipta|版权所有)([^\d\n]{0,30})\d{4}(?: ?- ?\d{2,4})?~iu', '~\s+~' ), array( '$1$2', ' ' ), self::low( $text ) ) );
	}
}
