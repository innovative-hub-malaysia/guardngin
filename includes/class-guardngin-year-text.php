<?php
/**
 * Finds the year in a copyright line: "© 2020", "Copyright © 2018 - 2024", "2024 © Name". In HTML, in short codes of Divi, in blocks of
 * WordPress and Divi 5, and in PHP files. Only a year that stands directly at the sign or the word. Every other number stays: a
 * registration number, the year of a law or of a standard, "since 2005".
 *
 * Nothing is parsed and written again. Only the four digits of a year change, everything else stays byte for byte. lane copyright-year.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Year_Text
 */
class GuardNgin_Year_Text {

	/** The sign, as text and as code, and the word. "5(c)" is a part of a law. */
	const MARK = '(?:\xC2\xA9|&copy;|&\#0*169;|&\#x0*a9;|\\\\u00a9|(?<![\w)])\(c\)|(?<![\w/.\#=-])copyrights?(?![\w/=-]))';

	/** Tags that only change how words look, also as Divi 5 and WordPress write them in the head of a block. */
	const SOFT = '(?:</?(?:span|strong|b|em|i|u|small|font|a|bdi|time)\b[^<>]*>|\\\\u003c/?(?:span|strong|b|em|i|u|small|font|a|bdi|time)\b(?:(?!\\\\u003[ce])[^"])*\\\\u003e)';

	/** Space. */
	const GAP = '(?:\s|\xC2\xA0|&nbsp;|&\#160;|\\\\u00a0|\\\\[nrt])';

	/** From one year to another one. */
	const DASH = '(?:-|\xE2\x80\x90|\xE2\x80\x91|\xE2\x80\x92|\xE2\x80\x93|\xE2\x80\x94|&ndash;|&mdash;|&\#821[12];|&\#x201[34];|\\\\u201[34]|\~|/|to\b|till?\b|until\b|through\b)';

	/** A year that a program writes, or the word for it. */
	const LIVE = '(?:present|now\b|today|current|date\b|\[(?!/)|<script|<\?|\\\\u003cscript|\{\{|%%|@ET-)';

	/** Words for what somebody else has made. */
	const PICTURE = '(?:(?:all|some|cover|header|main|hero|stock|background|title|product|site|website)\s+)?(?:photo(?:s|graphs?|graphy|\(s\))?|images?(?:\(s\))?|fotos?|imagery|pictures?|illustrations?|artwork|gambar|map(?:s|\s+data)?)(?:\s+(?:credits?|source))?';

	/** "Photo © 2019 John Doe", "Images: Somebody © 2019": the line of somebody else. Not "Photo Studio Name © 2020". */
	const PHOTO = '~(?:^|[.,;:!?/()-]\s*)' . self::PICTURE . '(?:\s*$|\s*:|\s+(?:by|from|via|courtesy|of|oleh)\b)~i';

	/** "Designed by Somebody © 2019". */
	const MAKER = '~\b(?:design(?:ed)?|develop(?:ed|ment)?|built|made|created|coded|crafted|powered|hosted|theme|template|web(?:site|page)?|site)\s+by\b|\b(?:direka|dibina|dibangunkan)\s+(?:bentuk\s+)?oleh\b~i';

	/** Where a new line begins for a reader: a line break, a dash with space around it, a dot in the middle, the end of a sentence. Not "J. Doe" and "X Inc.". */
	const PARTS = '~\n|\s(?:-|\xE2\x80[\x93\x94]|&[nm]dash;|&\#821[12];|&\#x201[34];|\\\\u201[34])(?=\s|$)|&bull;|&middot;|&\#8226;|&\#0*183;|&\#x2022;|&\#x0*b7;|\\\\u2022|\\\\u00b7|&vert;|&\#0*124;|\b(?:[a-z]\.(?=\s+\S)|(?:sdn|bhd|inc|ltd|llc|co|corp|pte|pvt|jr|sr|mr|mrs|ms|dr|st|no)\.)(*SKIP)(*FAIL)|[.!?]+(?=\s|$)~i';

	/** "Established 1998": the year belongs to this word, and not to the sign behind it. */
	const SINCE = '~(?<![a-z])(?:established|estd?|since|founded|started|sejak|ditubuhkan)(?:\s+in)?[\s.:,-]*$~iD';

	/** So many letters in front of a year are looked at. */
	const FRONT = 400;

	/** Texts in these tags are for programs. */
	const CODE = '~<(script|style|textarea|noscript|svg|template)\b.*?</\1\s*>|<!--(?!\s*/?wp:).*?-->~is';

	/**
	 * Every copyright line with a year in it.
	 *
	 * @param string $text Text.
	 * @param int    $now  The present year.
	 * @return array Each one: at (place of the year that counts), is (that year), kind (old, now, later), line (the years as a person reads them).
	 */
	public static function find( $text, $now ) {
		return self::all( $text, $now )['own'];
	}

	/**
	 * Old years that stay because they look like the line of somebody else, when no other copyright line is in this text.
	 *
	 * @param string $text Text.
	 * @param int    $now  The present year.
	 * @return string[] The years as a person reads them.
	 */
	public static function others( $text, $now ) {
		$all = self::all( $text, $now );
		$out = array();
		foreach ( $all['others'] as $one ) {
			$text = substr_replace( $text, str_repeat( '.', $one['size'] ), $one['from'], $one['size'] );
			if ( 'old' === $one['kind'] ) {
				$out[] = $one['line'];
			}
		}
		if ( ! $out || $all['own'] ) {
			return array();
		}
		// Also one without a year, or with one that a program writes.
		preg_match_all( '~' . self::MARK . '~i', self::blank( $text ), $m, PREG_OFFSET_CAPTURE );
		foreach ( $m[0] as $one ) {
			if ( ! self::is_label( $text, $one[1] ) ) {
				return array();
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Every copyright line with a year in it, also those of somebody else.
	 *
	 * @param string $text Text.
	 * @param int    $now  The present year.
	 * @return array own, others. Each one: see find(), and from and size of the piece that was found.
	 */
	private static function all( $text, $now ) {
		$out  = array( 'own' => array(), 'others' => array() );
		$bare = self::blank( $text );
		$soft = '(?:' . self::GAP . '|' . self::SOFT . ')*';
		$year = '((?:19|20)\d\d)(?!\d)';
		// A year after it: "2018", "2018 - 2024", "2018 - present".
		$tail = $year . '(?:(' . $soft . self::DASH . $soft . ')((?:19|20)\d\d(?!\d)|' . self::LIVE . '|\d))?';
		$rule = array(
			'~' . self::MARK . '(?:' . $soft . '(?:[:@,.]' . $soft . ')?' . self::MARK . ')*' . $soft . '(?:[:@,]' . $soft . ')?' . $tail . '~i',
			// "2024 © Name", only when nothing stands in front of it.
			'~(?:^|[>|\]"]|\\\\u003e|\xE2\x80\xA2|\xC2\xB7)' . self::GAP . '*' . $tail . $soft . self::MARK . '(?!' . $soft . '(?:[:@,]' . $soft . ')?(?:19|20)\d\d(?!\d))~i',
		);
		foreach ( $rule as $n => $one ) {
			$at = 0;
			while ( preg_match( $one, $bare, $m, PREG_OFFSET_CAPTURE, $at ) ) {
				$at   = $m[0][1] + max( 1, strlen( $m[0][0] ) );
				$from = (int) $m[1][0];
				$to   = isset( $m[3] ) && -1 !== $m[3][1] ? $m[3][0] : '';
				if ( '' !== $to && ! preg_match( '~^\d{4}$~', $to ) ) {
					continue; // "2018 - present", a year made by a program, a date or "2018-24".
				}
				if ( '' === $to && preg_match( '~^' . $soft . '(?:,|&amp;|&|\+|and\b)' . $soft . '(?:19|20)\d\d(?!\d)~i', substr( $bare, $m[1][1] + 4, 300 ) ) ) {
					continue; // "2018, 2020": nobody knows what comes after that.
				}
				if ( preg_match( '~^' . $soft . '(?:Act|Akta)\b~', substr( $bare, $m[1][1] + 4, 300 ) ) ) {
					continue; // "Copyright 1987 Act".
				}
				$front = self::front( $bare, $n ? $m[1][1] : $m[0][1] );
				if ( $n && self::is_since( $front ) ) {
					continue;
				}
				$is = '' === $to ? $m[1] : $m[3];
				if ( ( '' !== $to && $from > (int) $to ) || self::is_label( $text, $is[1] ) ) {
					continue;
				}
				$out[ self::is_of_others( $front ) ? 'others' : 'own' ][ $is[1] ] = array(
					'at'   => $is[1],
					'is'   => (int) $is[0],
					'kind' => (int) $is[0] < $now ? 'old' : ( (int) $is[0] === $now ? 'now' : 'later' ),
					'line' => $from . ( '' === $to ? '' : '-' . $to ),
					'from' => $m[0][1],
					'size' => strlen( $m[0][0] ),
				);
			}
		}
		ksort( $out['own'] );
		return array( 'own' => array_values( $out['own'] ), 'others' => array_values( $out['others'] ) );
	}

	/**
	 * The same text with the present year.
	 *
	 * @param string $text Text.
	 * @param int    $now  The present year.
	 * @return array text, cuts (place => the four digits of before).
	 */
	public static function fresh( $text, $now ) {
		$cuts = array();
		foreach ( self::find( $text, $now ) as $one ) {
			if ( 'old' === $one['kind'] ) {
				$cuts[ $one['at'] ] = substr( $text, $one['at'], 4 );
				$text               = substr_replace( $text, (string) $now, $one['at'], 4 );
			}
		}
		return array( 'text' => $text, 'cuts' => $cuts );
	}

	/**
	 * The text without what is for programs, and every place stays where it is.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function blank( $text ) {
		$bare = preg_replace_callback(
			self::CODE,
			static function ( $m ) {
				// The first signs stay: "2018 - <script>" is a year that a program writes.
				return substr( $m[0], 0, 7 ) . str_repeat( "\x01", max( 0, strlen( $m[0] ) - 7 ) );
			},
			$text
		);
		return is_string( $bare ) ? $bare : '';
	}

	/**
	 * The text in front of a line, without the tags that only change how words look.
	 *
	 * @param string $bare See blank().
	 * @param int    $at   Where the line begins.
	 * @return string With a line break for each one, and a space for every other kind of space.
	 */
	private static function front( $bare, $at ) {
		$text = substr( $bare, max( 0, $at - self::FRONT ), min( $at, self::FRONT ) );
		return (string) preg_replace( array( '~' . self::SOFT . '~i', '~\s*(?:[\r\n]|\\\\[nr])\s*~', '~[^\S\n]|\xC2\xA0|&nbsp;|&\#160;|\\\\u00a0|\\\\t~i' ), array( '', "\n", ' ' ), $text );
	}

	/**
	 * Is the year behind this text the one of the beginning? Also when the word stands in another tag.
	 *
	 * @param string $front See front().
	 * @return bool
	 */
	private static function is_since( $front ) {
		return 1 === preg_match( self::SINCE, (string) preg_replace( '~<[^<>]*>|\[/?[a-z][^\[\]]*\]|\\\\u003c(?:(?!\\\\u003e).)*\\\\u003e~is', ' ', $front ) );
	}

	/**
	 * Does the text in front say that this line is about somebody else?
	 *
	 * @param string $front See front().
	 * @return bool
	 */
	private static function is_of_others( $front ) {
		// Not behind another tag, a dividing sign, or the name of a value in the head of a block.
		$line = preg_split( '~[<>|\]\x01]|\\\\u003[ce]|\xE2\x80\xA2|\xC2\xB7|":\s*"|",\s*"|\["~', $front );
		$part = array_map( 'trim', preg_split( self::PARTS, (string) end( $line ) ) );
		$last = (string) end( $part );
		// "Photo - John Doe © 2019": only the word, and then the dividing sign.
		$word = (string) prev( $part );
		return preg_match( self::PHOTO, $last ) || preg_match( self::MAKER, $last ) || preg_match( '~^' . self::PICTURE . '\s*:?$~iD', $word );
	}

	/**
	 * Is this place inside a tag, a short code, or a value of a block that nobody reads, such as its name in the editor?
	 *
	 * @param string $text Text.
	 * @param int    $at   Place.
	 * @return bool
	 */
	private static function is_label( $text, $at ) {
		$before = substr( $text, max( 0, $at - 20000 ), min( $at, 20000 ) );
		$block  = strrpos( $before, '<!-- wp:' );
		if ( false !== $block && false === strpos( $before, '-->', $block ) ) {
			return ! self::is_read( substr( $before, $block ) );
		}
		if ( preg_match( '~<[a-z][^<>]*$~iD', $before ) ) {
			return true;
		}
		// A short code with a value: [et_pb_text admin_label="Copyright 2020"].
		return 1 === preg_match( '~\[[a-z][\w-]*\s(?:[^\[\]"\']|"[^"]*"|\'[^\']*\')*["\'][^"\'\]]*$~iD', $before );
	}

	/**
	 * Does a person read this value in the head of a block?
	 *
	 * @param string $head From the start of the block until the year.
	 * @return bool
	 */
	private static function is_read( $head ) {
		$json = strpos( $head, '{' );
		if ( false === $json ) {
			return false;
		}
		$path = array();
		$key  = '';
		$size = strlen( $head );
		for ( $i = $json; $i < $size; ++$i ) {
			if ( '"' === $head[ $i ] ) {
				$end = $i + 1;
				while ( $end < $size && '"' !== $head[ $end ] ) {
					$end += '\\' === $head[ $end ] ? 2 : 1;
				}
				if ( $end >= $size ) {
					break; // The year is in this one.
				}
				if ( preg_match( '~\G\s*:~', $head, $m, 0, $end + 1 ) ) {
					$key = substr( $head, $i + 1, $end - $i - 1 );
				}
				$i = $end;
			} elseif ( '{' === $head[ $i ] || '[' === $head[ $i ] ) {
				$path[] = $key;
				$key    = '';
			} elseif ( '}' === $head[ $i ] || ']' === $head[ $i ] ) {
				array_pop( $path );
			}
		}
		$path[] = $key;
		return ! preg_grep( '~adminLabel|metadata|class|css|^id$|url$|attributes~i', $path );
	}
}
