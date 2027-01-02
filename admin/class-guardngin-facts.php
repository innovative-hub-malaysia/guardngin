<?php
/**
 * What a check says about a point, in a form that is easy to read: what was found as label and value, every file in its own line, and
 * the rest as sentences. The texts themselves stay as the checks write them: the command line and the report show them too.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Facts
 */
class GuardNgin_Facts {

	/** How a sentence starts that is a fact with its name. Every other sentence with a colon stays a sentence. */
	const LABELS = array( 'After 7 days', 'Biggest', 'Child theme', 'Emails', 'Files and folders looked at', 'For example', 'Forms', 'Free space inside', 'In the next night', 'Last one', 'Moved', 'Not sent', 'Number of the hole', 'Plugins', 'Public list', 'Reason', 'Sent', 'Settings', 'Tables', 'The first enquiry', 'The last one', 'The others', 'The record covers', 'Waiting', 'WordPress address' );

	/** A file or an address inside a text: a folder with something in it. Not "and/or". */
	const PLACE = '~((?<![\w.\-/])(?:https?://|(?:[\w.\-]+/){2,}|(?:wp-[a-z]+|uploads|plugins|themes)/|[\w\-]+/(?=[\w\-]+\.\w))[^\s,;"<>()\[\]]*[^\s,;:."<>()\[\]])~u';

	/** Words that tell the reader to do something, at the start of a sentence or of its second half. */
	const TASK = '(?:(?:only |and |so )?then |and |first |or |else |please |better |also |so )*(?:add|allow|approve|ask|change|check|choose|clean|clear|click|close|compare|confirm|copy|correct|create|delete|download|find|get|give|go to|ignore|install|keep|leave|let|look|make|move|open|press|put|refuse|remove|replace|save|see|send|set|switch|take|tell|test|try|turn|type|update(?! failed)|upload|use|write)\\b(?!\\w|-)';

	/** A sentence that starts like this says when something has to be done. */
	const WHEN = '(?:after|before|for|if|in|on|to|until|when|with)\\b';

	/**
	 * The sentences of a text.
	 *
	 * @param string $text Text.
	 * @return array
	 */
	public static function sentences( $text ) {
		$text  = trim( $text );
		$parts = '' === $text ? array() : preg_split( '~(?<=[.?!])\s+(?=["(]?\p{Lu}|\d+ of \d+ )~u', $text );
		return false === $parts ? array( $text ) : $parts; // Letters that are no UTF-8.
	}

	/**
	 * The facts of a text, and its other sentences.
	 *
	 * @param string $title  What was found. A number at its end says how many names come first in the text.
	 * @param string $detail Text.
	 * @return array facts: lists of label, lines, and code = they are names of files and the like. more: sentences.
	 */
	public static function split( $title, $detail ) {
		$parts = self::sentences( $detail );
		$n     = preg_match( '~: (\d+)$~D', $title, $m ) ? (int) $m[1] : 0;
		$out   = array( 'facts' => array(), 'more' => array() );
		foreach ( $parts as $k => $part ) {
			$text = '.' === substr( $part, -1 ) ? substr( $part, 0, -1 ) : $part;
			if ( preg_match( '~^(' . implode( '|', self::LABELS ) . '): (.+)$~Ds', $text, $m ) ) {
				$list           = self::names( $m[2], 0 );
				// A word or a number there is no name of a machine.
				$out['facts'][] = $list ? array( $m[1], $list['lines'], $list['code'] && preg_match( '~[/_.]|-\d~', $m[2] ) ) : array( $m[1], array( $m[2] ), false );
				continue;
			}
			$list = 0 === $k ? self::names( $text, $n ) : array();
			if ( 0 === $k && preg_match( '~ in \S+/\S+(?::\d+| on line \d+)~', $text ) ) {
				$out['facts'][] = array( 'Error', array( $text ), false );
			} elseif ( $list ) {
				$out['facts'][] = array( self::label( $list ), $list['lines'], $list['code'] );
			} else {
				$out['more'][] = $part;
			}
		}
		return $out;
	}

	/**
	 * The same sentences for a reader who has nothing to do: what it is stays, and what somebody has to do about it goes. So does what
	 * only our team does. "Never delete these" stays: it is no work, and it can matter. The data, the command line and the report
	 * have every sentence, because our team works with them.
	 *
	 * @param array $sentences Sentences.
	 * @return array Sentences.
	 */
	public static function calm( $sentences ) {
		$task = '~^' . self::TASK . '|^' . self::WHEN . '[^:]*?[,:] ' . self::TASK . '|\?$|: delete\b| first\.$|\bask (?:for|the|them|who)\b|\b(?:a person|somebody|they|you) (?:can|has to|have to|may have to|must)\b|\blet them\b| > \p{Lu}~iu';
		$out  = array();
		$gone = false;
		foreach ( $sentences as $text ) {
			$text = preg_replace( '~, the team [^,.;()]+~', '', $text );
			// "Nobody has the password: ask the hosting company." and "It can have another name, so look there first.": half of it is a fact.
			$half = preg_match( '~^' . self::WHEN . '~i', $text ) ? $text : preg_replace( array( '~, (?!so |and |then )' . self::TASK . '[^:.]*(?=: )~i', '~(?:: |, (?:so |and )|; )' . self::TASK . '.*$~i' ), array( '', '.' ), $text );
			$not  = preg_match( '~^(?:never|(?:please )?do not) ~i', $text );
			// "Free plugin: delete." has no fact in its first half.
			if ( $not ? preg_match( '~ before (?:that|this)\.$~', $text ) : ( ( $half !== $text && substr_count( $half, ' ' ) < 3 ) || preg_match( $task, $half ) || ( $gone && preg_match( '~^(?:(?:only )?then|else|or|if not|after that|until then)\b~i', $half ) ) ) ) {
				$gone = true;
				continue;
			}
			$out[] = $half;
			$gone  = $half !== $text;
		}
		return $out;
	}

	/**
	 * Is this text a list of names?
	 *
	 * @param string $text Without the full stop.
	 * @param int    $n    So many they must be, when they are more than single words. 0 = nobody knows.
	 * @return array lines, code. Empty: it is a sentence.
	 */
	private static function names( $text, $n ) {
		if ( strpos( $text, ' | ' ) ) {
			return array( 'lines' => explode( ' | ', $text ), 'code' => true );
		}
		$rest  = preg_match( '~^(.+) and (\d+) more$~Ds', $text, $m ) ? (int) $m[2] : 0;
		$lines = preg_split( '~, (?!a link on )~', $rest ? $m[1] : $text ); // The page belongs to its link.
		$code  = true;
		foreach ( $lines as $line ) {
			// One word, or one to another, and perhaps something in brackets. A word with a capital and nothing else is a sentence.
			$code = $code && preg_match( '~^\S+(?: to \S+)?(?: \([^()]*\))?$~D', $line ) && ! preg_match( '~^\p{Lu}\p{L}*$~Du', $line );
		}
		if ( ! $code && ( count( $lines ) + $rest !== $n || ! preg_match( '~^[\p{Ll}\d/.]~u', $text ) ) ) {
			return array();
		}
		if ( $rest ) {
			$lines[] = 'and ' . $rest . ' more';
		}
		return array( 'lines' => $lines, 'code' => $code );
	}

	/**
	 * The name of a list that has none.
	 *
	 * @param array $list From names().
	 * @return string
	 */
	private static function label( $list ) {
		$one   = 1 === count( $list['lines'] );
		$lines = preg_grep( '~^and \d+ more$~D', $list['lines'], PREG_GREP_INVERT );
		if ( $lines && ! preg_grep( '~^(?:https?:/)?/~', $lines, PREG_GREP_INVERT ) ) {
			return $one ? 'Address' : 'Addresses';
		}
		if ( ! $list['code'] ) {
			return 'Which';
		}
		if ( $lines && ! preg_grep( '~/|^\.|(?:_log|\.(?:php\d?|phtml|phar|js|css|html?|txt|xml|json|ini|log|sql|zip|gz|tar|bak|old|jpe?g|png|gif|webp|svg|ico|pdf))(?: |$)~i', $lines, PREG_GREP_INVERT ) ) {
			return $one ? 'File' : 'Files';
		}
		return 'Which';
	}

	/**
	 * A text with its files and addresses in the letters of a machine.
	 *
	 * @param string $text Text.
	 * @return string HTML, escaped.
	 */
	public static function text( $text ) {
		$parts = preg_split( self::PLACE, $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		$html  = '';
		foreach ( false === $parts ? array( $text ) : $parts as $n => $part ) {
			$html .= $n % 2 ? self::code( $part ) : esc_html( $part );
		}
		return $html;
	}

	/**
	 * The facts as a list with their names, and under it the sentences.
	 *
	 * @param array $facts Lists of label, lines, code, and perhaps true = a person opens these pages, so they are links.
	 * @param array $more  Sentences.
	 * @return string HTML, escaped.
	 */
	public static function html( $facts, $more ) {
		$html = '';
		foreach ( $facts as $fact ) {
			$html .= '<div><dt>' . esc_html( $fact[0] ) . '</dt><dd>';
			foreach ( $fact[1] as $line ) {
				// A file in a single text has a line of its own. No line begins with the full stop behind it.
				$text  = 1 === count( $fact[1] ) ? preg_replace( '~</code>[.,;] ~', '</code> ', self::text( $line ) ) : self::text( $line );
				if ( ! empty( $fact[3] ) && preg_match( '~^https?://\S+$~D', $line ) ) {
					$html .= '<span><a href="' . esc_url( $line ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $line ) . '</a></span>';
					continue;
				}
				$html .= $fact[2] && ! preg_match( '~^and \d+ more$~D', $line ) ? self::code( $line ) : '<span>' . $text . '</span>';
			}
			$html .= '</dd></div>';
		}
		return ( $html ? '<dl class="gn-facts">' . $html . '</dl>' : '' ) . ( $more ? '<p>' . self::text( implode( ' ', $more ) ) . '</p>' : '' );
	}

	/**
	 * A name of a file, or an address. A long one may go on in the next line behind a slash, and not at the first hyphen.
	 *
	 * @param string $name Name.
	 * @return string HTML, escaped.
	 */
	private static function code( $name ) {
		$html = esc_html( $name );
		return '<code>' . ( strlen( $name ) > 36 ? preg_replace( '~(?<=[^/])/(?=[^/])~', '/<wbr>', $html ) : $html ) . '</code>';
	}

	/**
	 * About how many lines are they on a page?
	 *
	 * @param array $facts Lists of label, lines, code.
	 * @param array $more  Sentences.
	 * @return int
	 */
	public static function size( $facts, $more ) {
		$n = (int) ceil( strlen( implode( ' ', $more ) ) / 90 );
		foreach ( $facts as $fact ) {
			foreach ( $fact[1] as $line ) {
				$n += (int) ceil( strlen( $line ) / 70 );
			}
		}
		return $n;
	}
}
