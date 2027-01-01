<?php
/**
 * Takes the links to one address out of a text: HTML, blocks of WordPress, short codes of Divi. Only the link and what belongs to it alone:
 * an empty list item, one separator beside it, a module that had nothing else. What would leave a gap or half a sentence stays as it is.
 *
 * Nothing is parsed and written again. Everything in front of the cut and behind it stays byte for byte.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Link_Out
 */
class GuardNgin_Link_Out {

	/** Signs between two links. The weak ones also stand inside of words and sentences. */
	const SIGN = '(?:\||\xC2\xA6|\xE2\x80\xA2|\xC2\xB7|\xE2\x80\xBA|\xC2\xBB|&\#124;|&vert;|&\#8226;|&bull;|&\#183;|&middot;|&raquo;|&rsaquo;)';
	const WEAK = '(?:-|/|\xE2\x80\x93|\xE2\x80\x94|&\#8211;|&ndash;|&\#8212;|&mdash;)';

	/** Space inside of a line, and any space. */
	const GAP  = '(?:[ \t]|&nbsp;|&\#160;|\xC2\xA0)';
	const ROOM = '(?:[ \t\r\n]|&nbsp;|&\#160;|\xC2\xA0)';

	/** Tags that only change how words look. */
	const SOFT = 'span|strong|b|em|i|u|small|font|sup|sub';

	/** Tags that can go when nothing is left in them. */
	const HARD = 'p|li|div|h[1-6]|center|nav';

	/** A div with such a class is a part of the layout. */
	const LAYOUT = '~\b(?:col|column|row|grid|container|et_pb_\w+|elementor[\w-]*)\b|wp-block-(?:columns?|group|cover)~i';

	/** A link with everything in it. */
	const LINK = '~<a\s(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?</a\s*>~is';

	/**
	 * Take the links out.
	 *
	 * @param string   $text Text.
	 * @param callable $is   Gets an address: is it the one?
	 * @return array text, out (how many were taken out), words (the texts of these links).
	 */
	public static function out( $text, $is ) {
		$out  = self::divi( $text, $is );
		$text = $out['text'];
		$from = 0;
		// Without blocks WordPress and Divi make a new line of every line in the text.
		$lines = false === strpos( $text, '<!-- wp:' );
		while ( $from <= strlen( $text ) ) {
			$one = self::next( $text, $is, $from );
			if ( ! $one ) {
				break;
			}
			list( $start, $end, $words, $module ) = $one;
			$cut = self::is_code( $text, $start ) ? null : ( $module ? self::module( $text, $start, $end ) : self::cut( $text, $start, $end, $lines ) );
			if ( ! $cut || ! self::is_even( substr( $text, $cut[0], $cut[1] - $cut[0] ) ) || '' === trim( substr( $text, 0, $cut[0] ) . substr( $text, $cut[1] ) ) ) {
				$from = $end; // It stays.
				continue;
			}
			$text           = substr( $text, 0, $cut[0] ) . substr( $text, $cut[1] );
			$from           = min( $from, $cut[0] );
			$out['words'][] = $words;
			++$out['out'];
		}
		$out['text'] = $text;
		return $out;
	}

	/**
	 * Modules of Divi 5. They are blocks, and their texts are values in the head of the block.
	 *
	 * @param string   $text Text.
	 * @param callable $is   See out().
	 * @return array See out().
	 */
	private static function divi( $text, $is ) {
		$out = array( 'text' => $text, 'out' => 0, 'words' => array() );
		$at  = 0;
		while ( preg_match( '~<!-- wp:(divi/[a-z-]+)\s+(\{.*?\})\s+(/?)-->~s', $out['text'], $m, PREG_OFFSET_CAPTURE, $at ) ) {
			$start = $m[0][1];
			$at    = $start + strlen( $m[0][0] );
			$data  = json_decode( $m[2][0], true );
			$head  = $m[2][0];
			$found = array( 'out' => 0, 'words' => array(), 'whole' => '' );
			if ( ! is_array( $data ) || ! preg_match( '~<!-- wp:divi/~', $m[0][0] ) ) {
				continue;
			}
			array_walk_recursive(
				$data,
				static function ( $value, $key ) use ( &$head, &$found, $is, $m ) {
					if ( ! is_string( $value ) || '' === $value ) {
						return;
					}
					if ( 'linkUrl' === $key && 'divi/button' === $m[1][0] && $is( $value ) ) {
						$found['whole'] = 'Sitemap';
						return;
					}
					$new = false !== stripos( $value, '<a ' ) ? self::out( $value, $is ) : null;
					if ( $new && $new['out'] ) {
						$head            = str_replace( self::json( $value ), self::json( $new['text'] ), $head );
						$found['out']   += $new['out'];
						$found['words']  = array_merge( $found['words'], $new['words'] );
					} elseif ( $new && 'divi/text' === $m[1][0] && preg_match( '~^\s*(?:<(p|div)\b[^>]*>\s*)?(<a\s.*</a>)\s*(?:</\1>)?\s*$~is', $value, $a ) && 1 === preg_match_all( self::LINK, $value ) && $is( self::attribute( $a[2], 'href' ) ) ) {
						$found['whole'] = self::words( $value ); // Nothing else is in this module.
					}
				}
			);
			if ( '' !== $found['whole'] ) {
				$end = '/' === $m[3][0] ? $at : ( preg_match( '~^\s*<!-- /wp:' . $m[1][0] . ' -->~', substr( $out['text'], $at ), $b ) ? $at + strlen( $b[0] ) : 0 );
				$cut = $end && ! preg_match( '~"background"\s*:~', $head ) ? self::module( $out['text'], $start, $end ) : null;
				if ( $cut ) {
					$out['text']    = substr( $out['text'], 0, $cut[0] ) . substr( $out['text'], $cut[1] );
					$out['words'][] = $found['whole'];
					++$out['out'];
					$at = $cut[0];
				}
				continue;
			}
			if ( $found['out'] && $head !== $m[2][0] && is_array( json_decode( $head, true ) ) ) {
				$out['text']  = substr( $out['text'], 0, $m[2][1] ) . $head . substr( $out['text'], $m[2][1] + strlen( $m[2][0] ) );
				$out['out']  += $found['out'];
				$out['words'] = array_merge( $out['words'], $found['words'] );
				$at          += strlen( $head ) - strlen( $m[2][0] );
			}
		}
		return $out;
	}

	/**
	 * A text as it stands in the head of a block.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function json( $text ) {
		return substr( serialize_block_attributes( array( $text ) ), 1, -1 );
	}

	/**
	 * The next link, button or block that leads there.
	 *
	 * @param string   $text Text.
	 * @param callable $is   See out().
	 * @param int      $from Begin here.
	 * @return array|null Start, end, its words, and whether it is a whole module.
	 */
	private static function next( $text, $is, $from ) {
		$best = null;
		$find = array(
			array( self::LINK, 'href', false ),
			array( '~\[et_pb_button\s[^\]]*\](?:' . self::ROOM . '*\[/et_pb_button\])?~i', 'button_url', true ),
		);
		foreach ( $find as $f ) {
			$at = $from;
			while ( preg_match( $f[0], $text, $m, PREG_OFFSET_CAPTURE, $at ) ) {
				list( $all, $start ) = $m[0];
				$at                  = $start + strlen( $all );
				if ( null !== $best && $start >= $best[0] ) {
					break;
				}
				if ( $is( self::attribute( $all, $f[1] ) ) ) {
					$words = $f[2] ? self::attribute( $all, 'button_text' ) : self::words( $all );
					$best  = array( $start, $at, $words, $f[2] );
					break;
				}
			}
		}
		$at = $from;
		while ( preg_match( '~<!-- wp:navigation-link\s+(\{.*?\})\s+/-->~s', $text, $m, PREG_OFFSET_CAPTURE, $at ) ) {
			list( $all, $start ) = $m[0];
			$at                  = $start + strlen( $all );
			$data                = json_decode( $m[1][0], true );
			if ( null !== $best && $start >= $best[0] ) {
				break;
			}
			$page = isset( $data['id'], $data['type'] ) && 'page' === $data['type'] ? '?page_id=' . (int) $data['id'] : '';
			if ( is_array( $data ) && ( ( isset( $data['url'] ) && $is( (string) $data['url'] ) ) || ( '' !== $page && $is( $page ) ) ) ) {
				$best = array( $start, $at, self::words( isset( $data['label'] ) ? (string) $data['label'] : '' ), true );
				break;
			}
		}
		return $best;
	}

	/**
	 * An attribute of a tag or a short code.
	 *
	 * @param string $tag  Text that begins with the tag.
	 * @param string $name Its name.
	 * @return string Empty = it has none.
	 */
	public static function attribute( $tag, $name ) {
		return preg_match( '~^.(?:[^>\]"\']|"[^"]*"|\'[^\']*\')*?\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>\]]+))~is', $tag, $m ) ? html_entity_decode( trim( end( $m ) ), ENT_QUOTES, 'UTF-8' ) : '';
	}

	/**
	 * The words that a person reads.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function words( $html ) {
		$text = html_entity_decode( (string) preg_replace( '~<[^>]*>~', ' ', $html ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( '~(?:\s|\xC2\xA0)+~', ' ', $text ) );
	}

	/**
	 * Is this place inside a program, a style or a comment? Nobody knows what a cut does there.
	 *
	 * @param string $text Text.
	 * @param int    $at   Place.
	 * @return bool
	 */
	private static function is_code( $text, $at ) {
		$before = substr( $text, 0, $at );
		foreach ( array( 'script', 'style', 'textarea', 'pre', 'code', 'svg', 'select' ) as $tag ) {
			if ( preg_match_all( '~<' . $tag . '[\s>]~i', $before ) > preg_match_all( '~</' . $tag . '\s*>~i', $before ) ) {
				return true;
			}
		}
		return substr_count( $before, '<!--' ) > substr_count( $before, '-->' );
	}

	/**
	 * Does a piece close every tag, block and short code that it opens, and nothing else?
	 *
	 * @param string $piece Text.
	 * @return bool
	 */
	private static function is_even( $piece ) {
		$open = array();
		preg_match_all( '~<(/?)([a-z][a-z0-9]*)\b[^>]*?(/?)>|<!--\s(/?)(wp:[\w/-]+)\s.*?(/?)-->|\[(/?)(et_pb_\w+)[^\]]*?(/?)\]~is', $piece, $all, PREG_SET_ORDER );
		$pair = false !== stripos( $piece, '[/et_pb_button]' );
		foreach ( $all as $m ) {
			$m    = array_values( array_slice( array_pad( $m, 10, '' ), '' !== ( isset( $m[8] ) ? $m[8] : '' ) ? 7 : ( '' !== ( isset( $m[5] ) ? $m[5] : '' ) ? 4 : 1 ), 3 ) );
			$name = strtolower( $m[1] );
			if ( '/' === $m[2] || in_array( $name, array( 'br', 'img', 'hr', 'input', 'wbr' ), true ) || ( 'et_pb_button' === $name && ! $pair ) ) {
				continue;
			}
			if ( '/' !== $m[0] ) {
				$open[] = $name;
			} elseif ( array_pop( $open ) !== $name ) {
				return false;
			}
		}
		return ! $open;
	}

	/**
	 * What goes with a link?
	 *
	 * @param string $text  Text.
	 * @param int    $s     Start of the link.
	 * @param int    $e     Its end.
	 * @param bool   $lines Is a new line in the text one on the page too?
	 * @return int[]|null Start and end of the cut. Null = it cannot be taken out cleanly.
	 */
	private static function cut( $text, $s, $e, $lines ) {
		for ( $n = 0; $n < 20; $n++ ) {
			$l = substr( $text, 0, $s );
			$r = substr( $text, $e );
			if ( preg_match( '~<(' . self::SOFT . ')\b[^>]*>' . self::ROOM . '*$~iD', $l, $a ) && preg_match( '~^' . self::ROOM . '*</' . $a[1] . '\s*>~i', $r, $b ) ) {
				$s -= strlen( $a[0] );
				$e += strlen( $b[0] );
				continue;
			}
			// Is it alone in something?
			if ( preg_match( '~<(' . self::HARD . ')\b[^>]*>' . self::ROOM . '*$~iD', $l, $a ) && preg_match( '~^' . self::ROOM . '*</' . $a[1] . '\s*>~i', $r, $b ) ) {
				if ( 'div' === strtolower( $a[1] ) && preg_match( self::LAYOUT, self::attribute( $a[0], 'class' ) ) ) {
					return null;
				}
				list( $s, $e ) = self::block( $text, $s - strlen( $a[0] ), $e + strlen( $b[0] ) );
				if ( 'li' === strtolower( $a[1] ) && preg_match( '~<(ul|ol)\b[^>]*>' . self::ROOM . '*$~iD', substr( $text, 0, $s ), $a ) && preg_match( '~^' . self::ROOM . '*</' . $a[1] . '\s*>~i', substr( $text, $e ), $b ) ) {
					list( $s, $e ) = self::block( $text, $s - strlen( $a[0] ), $e + strlen( $b[0] ) ); // The only one in its list.
				}
				if ( ! self::is_alone( $text, $s, $e ) ) {
					return self::tidy( $text, $s, $e );
				}
				continue;
			}
			if ( preg_match( '~\[(et_pb_\w+)[^\]]*\]' . self::ROOM . '*$~iD', $l, $a ) && preg_match( '~^' . self::ROOM . '*\[/' . $a[1] . '\]~i', $r, $b ) ) {
				// Only a module for text is nothing without its text, and only when it does not look like something by itself.
				if ( ! in_array( strtolower( $a[1] ), array( 'et_pb_text', 'et_pb_code' ), true ) || preg_match( '~\sbackground_\w+="[^"]~i', $a[0] ) ) {
					return null;
				}
				return self::module( $text, $s - strlen( $a[0] ), $e + strlen( $b[0] ) );
			}
			$is_html = preg_match( '~<!-- wp:html -->' . self::ROOM . '*$~D', $l, $a ) && preg_match( '~^' . self::ROOM . '*<!-- /wp:html -->~', $r, $b );
			if ( $is_html ) {
				$s -= strlen( $a[0] );
				$e += strlen( $b[0] );
				return self::is_alone( $text, $s, $e ) ? null : self::tidy( $text, $s, $e );
			}
			if ( self::is_alone( $text, $s, $e ) ) {
				return null; // A cell of a table, or a tag that nobody knows here.
			}
			// What stands beside it in the same line?
			$left  = self::beside( $l, true, $lines );
			$right = self::beside( $r, false, $lines );
			if ( 'words' === $left[0] || 'words' === $right[0] ) {
				return null;
			}
			if ( 'half' === $left[0] || 'half' === $right[0] ) {
				// "A | <b>Link</b> | B", and one of the signs is inside of the tag: that one goes.
				return 'sign' === $right[0] ? array( $s, $e + $right[1] ) : ( 'sign' === $left[0] ? array( $s - $left[1], $e ) : null );
			}
			if ( 'sign' === $right[0] ) {
				$e += $right[1];
				if ( 'edge' === self::beside( substr( $text, $e ), false, $lines )[0] && 'edge' === $left[0] ) {
					continue; // "Link |" alone in its line.
				}
				// "A | Link | B": the sign in front of it stays.
				return array( $s, $e );
			}
			if ( 'sign' === $left[0] ) {
				if ( 'edge' !== $right[0] ) {
					return array( $s, $e + $right[1] );
				}
				$s -= $left[1];
				if ( 'edge' === self::beside( substr( $text, 0, $s ), true, $lines )[0] ) {
					continue;
				}
				return array( $s, $e );
			}
			if ( 'edge' !== $left[0] || 'edge' !== $right[0] ) {
				return 'edge' === $right[0] ? array( $s - $left[1], $e ) : array( $s, $e + $right[1] );
			}
			return self::line( $text, $s, $e, $lines );
		}
		return null;
	}

	/**
	 * Is a piece the only thing in the tag, block or short code around it?
	 *
	 * @param string $text Text.
	 * @param int    $s    Start.
	 * @param int    $e    End.
	 * @return bool
	 */
	private static function is_alone( $text, $s, $e ) {
		$l = substr( $text, 0, $s );
		$r = substr( $text, $e );
		return ( preg_match( '~<([a-z][a-z0-9]*)\b[^>]*>' . self::ROOM . '*$~iD', $l, $m ) && preg_match( '~^' . self::ROOM . '*</' . $m[1] . '\s*>~i', $r ) )
			|| ( preg_match( '~\[([a-z][\w-]*)[^\]]*\]' . self::ROOM . '*$~iD', $l, $m ) && preg_match( '~^' . self::ROOM . '*\[/' . $m[1] . '\]~i', $r ) )
			|| ( preg_match( '~<!-- wp:([a-z][\w/-]*)(?:\s(?:(?!-->)[^\n])*)?-->' . self::ROOM . '*$~D', $l, $m ) && preg_match( '~^' . self::ROOM . '*<!-- /wp:' . preg_quote( $m[1], '~' ) . ' -->~', $r ) );
	}

	/**
	 * The signs of a block of WordPress go with its only element.
	 *
	 * @param string $text Text.
	 * @param int    $s    Start.
	 * @param int    $e    End.
	 * @return int[]
	 */
	private static function block( $text, $s, $e ) {
		if ( preg_match( '~<!-- wp:([a-z][\w/-]*)(?:\s(?:(?!-->)[^\n])*)?-->\s*$~D', substr( $text, 0, $s ), $a ) && preg_match( '~^\s*<!-- /wp:' . preg_quote( $a[1], '~' ) . ' -->~', substr( $text, $e ), $b ) ) {
			return array( $s - strlen( $a[0] ), $e + strlen( $b[0] ) );
		}
		return array( $s, $e );
	}

	/**
	 * A module of Divi or a block that goes as a whole. When it was alone in its row, the row goes too.
	 *
	 * @param string $text Text.
	 * @param int    $s    Start.
	 * @param int    $e    End.
	 * @return int[]|null Null = the whole section would be empty.
	 */
	private static function module( $text, $s, $e ) {
		foreach ( array( 'column', 'row', '' ) as $n => $name ) {
			if ( ! self::is_alone( $text, $s, $e ) ) {
				return self::tidy( $text, $s, $e );
			}
			$l = substr( $text, 0, $s );
			$r = substr( $text, $e );
			$a = array();
			$b = array();
			if ( '' === $name ) {
				return null;
			}
			if ( preg_match( '~\[(et_pb_' . $name . '(?:_inner)?)\b[^\]]*\]' . self::ROOM . '*$~iD', $l, $a ) ) {
				preg_match( '~^' . self::ROOM . '*\[/' . $a[1] . '\]~i', $r, $b );
			} elseif ( preg_match( '~<!-- wp:(divi/' . $name . '(?:-inner)?)(?:\s(?:(?!-->)[^\n])*)?-->\s*$~D', $l, $a ) ) {
				preg_match( '~^\s*<!-- /wp:' . $a[1] . ' -->~', $r, $b );
			}
			if ( ! $b ) {
				return null;
			}
			$column = array( $s, $e );
			$s     -= strlen( $a[0] );
			$e     += strlen( $b[0] );
			if ( ! $n && ! self::is_alone( $text, $s, $e ) ) {
				return self::tidy( $text, ...$column ); // There are other columns in this row, and they keep their places.
			}
		}
		return null;
	}

	/**
	 * No empty line stays where a whole part was.
	 *
	 * @param string $text Text.
	 * @param int    $s    Start.
	 * @param int    $e    End.
	 * @return int[]
	 */
	private static function tidy( $text, $s, $e ) {
		if ( preg_match( '~[ \t\r\n]*\n[ \t]*$~D', substr( $text, 0, $s ), $a ) && preg_match( '~^[ \t\r]*(?:\n|$)~D', substr( $text, $e ) ) ) {
			$s -= strlen( $a[0] );
		}
		return array( $s, $e );
	}

	/**
	 * A link that is alone in its line: the line goes.
	 *
	 * @param string $text  Text.
	 * @param int    $s     Start.
	 * @param int    $e     End.
	 * @param bool   $lines See cut().
	 * @return int[]|null
	 */
	private static function line( $text, $s, $e, $lines ) {
		$new = '(?:<br\s*/?>' . ( $lines ? '[ \t\r]*\n?|\r?\n' : '\s*' ) . ')';
		$l   = substr( $text, 0, $s );
		$r   = substr( $text, $e );
		if ( preg_match( '~^' . self::GAP . '*' . $new . '~i', $r, $m ) ) {
			return array( $s, $e + strlen( $m[0] ) );
		}
		if ( preg_match( '~' . $new . self::GAP . '*$~iD', $l, $m ) ) {
			$s -= strlen( $m[0] );
			// "A |" would be the last line then.
			return 'sign' === self::beside( substr( $text, 0, $s ), true, $lines )[0] ? null : array( $s, $e );
		}
		return array( $s, $e );
	}

	/**
	 * What stands beside a link?
	 *
	 * @param string $text  Everything in front of it, or behind it.
	 * @param bool   $left  In front of it?
	 * @param bool   $lines See cut().
	 * @return array What: edge (the line begins or ends here), sign (a separator), link (another link, or the end of a sentence in front of it),
	 *               words, half (a separator that belongs to another tag). And how many bytes go with the link.
	 */
	private static function beside( $text, $left, $lines ) {
		if ( strlen( $text ) > 2000 ) {
			$text = $left ? 'x' . substr( $text, -2000 ) : substr( $text, 0, 2000 ) . 'x'; // Enough for one line.
		}
		$gap  = $lines ? self::GAP : self::ROOM;
		$sign = self::SIGN . '|(?:' . ( $left ? '(?<=[\s>;\xA0])' : '' ) . self::WEAK . ( $left ? '' : '(?=[\s<&\xC2])' ) . ')|,';
		$sign = '(?:' . $sign . '|<(?:' . self::SOFT . ')\b[^>]*>' . $gap . '*' . self::SIGN . $gap . '*</(?:' . self::SOFT . ')\s*>)';
		$edge = $left ? '(?:^|<br\s*/?>|</?(?!(?:' . self::SOFT . '|a|img)\b)[a-z][^>]*>|-->|\]' . ( $lines ? '|\n' : '' ) . ')' : '(?:$|<br\b|</?(?!(?:' . self::SOFT . '|a|img)\b)[a-z]|<!--|\[' . ( $lines ? '|\r?\n' : '' ) . ')';
		$soft = '(?:' . $gap . '|</?(?:' . self::SOFT . ')\b[^>]*>)*';
		$is   = static function ( $what ) use ( $text, $left ) {
			return preg_match( $left ? '~' . $what . '$~iD' : '~^' . $what . '~i', $text, $m ) ? strlen( $m[0] ) : -1;
		};
		$size = $is( $gap . '*' . $sign . $gap . '*' );
		if ( $size >= 0 ) {
			return array( 'sign', $size );
		}
		$size = max( 0, $is( $gap . '*' ) );
		if ( $is( $left ? $edge . $gap . '*' : $gap . '*' . $edge ) >= 0 || $is( $left ? $edge . $soft : $soft . $edge ) >= 0 ) {
			return array( 'edge', $size );
		}
		if ( $is( $left ? $sign . $soft : $soft . $sign ) >= 0 ) {
			return array( 'half', 0 );
		}
		if ( $is( $left ? '</a\s*>' . $soft : $soft . '<a\s' ) >= 0 || ( $left && $is( '[.!?]' . $soft ) >= 0 ) ) {
			return array( 'link', $size );
		}
		return array( 'words', 0 );
	}
}
