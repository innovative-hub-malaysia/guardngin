<?php
/**
 * The attributes of a tag, read the way a browser reads them: spaces around the "=", double, single and no quotes, capital letters, nothing
 * between two of them, and the first one counts when a name is there twice. Every check that reads a page asks here.
 *
 * Only for reading. A place that changes a page or a file has its own pattern, with the exact place of each letter.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Attribute
 */
class GuardNgin_Attribute {

	/** So many are read. */
	const MOST = 200;

	/** One attribute: name, and its value in double, single or no quotes. */
	const ONE = '~([^\s"\'<>/=]++)(?:\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s>"\'][^\s>]*+)))?~';

	/** A tag that begins something. A ">" between quotes does not end it. One with a quote that never ends is none: else it would take the next ones with it. */
	const TAG = '~<([a-z][a-z0-9:-]*+)((?:[\s/](?:[^<>"\']++|"[^"<]*+"|\'[^\'<]*+\')*+)?+)>~i';

	/**
	 * All attributes of a tag.
	 *
	 * @param string $tag  The tag, or only what stands in it behind its name.
	 * @param bool   $text False = as they stand there, with &amp; and the like.
	 * @return string[] Name in small letters => value. Empty = it has no value.
	 */
	public static function all( $tag, $text = true ) {
		$tag = (string) preg_replace( '~^\s*<[a-z][^\s/>]*~i', '', (string) $tag );
		$out = array();
		$at  = 0;
		// One after the other: a broken page can be one tag with a million words in it.
		for ( $i = 0; $i < self::MOST && preg_match( self::ONE, $tag, $m, PREG_OFFSET_CAPTURE, $at ); $i++ ) {
			$at    = $m[0][1] + strlen( $m[0][0] );
			$value = count( $m ) > 2 ? end( $m )[0] : '';
			$out  += array( strtolower( $m[1][0] ) => $text ? html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) : $value );
		}
		return $out;
	}

	/**
	 * One of them.
	 *
	 * @param string $tag  See all().
	 * @param string $name Name in small letters.
	 * @return string|null Without spaces at its ends. Null = the tag does not have it.
	 */
	public static function get( $tag, $name ) {
		if ( false === stripos( (string) $tag, $name ) ) {
			return null; // Mostly. A page can have thousands of tags.
		}
		$all = self::all( $tag );
		return isset( $all[ $name ] ) ? trim( $all[ $name ] ) : null;
	}

	/**
	 * A page with every attribute written in the same way, name="value", for a check that looks with patterns. Nobody gets this page to see.
	 *
	 * @param string $html Page.
	 * @return string
	 */
	public static function plain( $html ) {
		$new = preg_replace_callback(
			self::TAG,
			static function ( $m ) {
				if ( preg_match( '~^(?:\s++[^\s"\'<>/=A-Z]++(?:="[^"]*+"|=\'[^\']*+\')?+)*+\s*+/?+$~', $m[2] ) ) {
					return $m[0]; // It is written like that already.
				}
				$out = '<' . $m[1];
				$all = self::all( $m[2], false );
				if ( count( $all ) >= self::MOST ) {
					return $m[0]; // That is no tag.
				}
				foreach ( $all as $name => $value ) {
					$sign = false === strpos( $value, '"' ) ? '"' : "'";
					$out .= ' ' . $name . '=' . $sign . $value . $sign;
				}
				return $out . '>';
			},
			(string) $html
		);
		return null === $new ? (string) $html : $new; // PHP cannot read it in one piece: then as it is.
	}
}
