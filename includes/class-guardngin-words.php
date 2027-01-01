<?php
/**
 * The words of a point on the screen, from includes/words.json: what is wrong for the visitor, what it means, what to do.
 *
 * The checks keep their own technical titles. Those stay in the results, on the command line and in the events, and
 * the page shows them under Details. The table is made by tests/make-words.php.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Words
 */
class GuardNgin_Words {

	/** Whom to ask. The plugin has no list of people. */
	const WHO = 'Innovative Hub';

	/** Older words inside the technical texts => the ones on this page. */
	const PLAIN = array(
		', not through WordPress' => ', from outside WordPress',
		'"This is known"'         => '"It is all right"',
		'"Email log"'             => '"Sent emails"',
		'"Signs of a hack"'       => '"Break-in check"',
		// The reader may be the client. The data and the report keep their words.
		'the client'                          => 'this company',
		'The client'                          => 'This company',
		'after the client was told'           => 'and whoever reads its email must know about it',
		'the list to the client'              => 'the list to the person who answers enquiries',
		'ask the client if'                   => 'ask the person who answers enquiries if',
		'the client uses ManageWP on their own' => 'somebody of this company uses ManageWP',
		'give them to the client'             => 'give them to the person who answers enquiries',
		'of a test never goes to the client'  => 'of a test never goes to the mailbox for real questions',
	);

	/**
	 * The table. Without its file (an update is half done) every point is shown with its own title.
	 *
	 * @var array|null
	 */
	private static $table = null;

	/**
	 * The table.
	 *
	 * @param string $part rows, buttons, areas or asks.
	 * @return array
	 */
	private static function table( $part ) {
		if ( null === self::$table ) {
			$file        = __DIR__ . '/words.json';
			$table       = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions -- a file of this plugin.
			self::$table = is_array( $table ) ? $table : array();
		}
		return isset( self::$table[ $part ] ) ? self::$table[ $part ] : array();
	}

	/**
	 * The rows for an id: the exact ones, or else the longest one with a star. "x (a)" is a row for a special case of x.
	 *
	 * @param string $id Id.
	 * @return array Rows, each with "special".
	 */
	private static function rows( $id ) {
		$found = array();
		foreach ( self::table( 'rows' ) as $row ) {
			foreach ( $row['ids'] as $name ) {
				$base = explode( ' (', $name )[0];
				if ( $base === $id || ( false !== strpos( $base, '*' ) && preg_match( '~^' . str_replace( '\*', '.+', preg_quote( $base, '~' ) ) . '$~D', $id ) ) ) {
					$found[ $base ][] = $row + array( 'special' => $base !== $name );
				}
			}
		}
		if ( isset( $found[ $id ] ) ) {
			return $found[ $id ];
		}
		uksort(
			$found,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		return $found ? reset( $found ) : array();
	}

	/**
	 * Does a title of the table fit? {n} is a number, everything else in brackets is any text. A title with " | " looks at the
	 * detail too.
	 *
	 * @param string $pattern Title in the table.
	 * @param string $title   Title of the point.
	 * @param string $detail  Its detail.
	 * @return array|null Values by name.
	 */
	private static function fits( $pattern, $title, $detail ) {
		$names = array();
		$regex = '';
		foreach ( preg_split( '~(\{\w+\})~', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE ) as $n => $part ) {
			if ( $n % 2 ) {
				$names[] = trim( $part, '{}' );
				$regex  .= '{n}' === $part ? '(\d+(?:[.,]\d+)?)' : '(.+)';
			} else {
				$regex .= preg_quote( $part, '~' );
			}
		}
		if ( ! preg_match( '~^' . $regex . '$~Ds', strpos( $pattern, ' | ' ) ? $title . ' | ' . $detail : $title, $m ) ) {
			return null;
		}
		$out = array();
		foreach ( $names as $n => $name ) {
			$out += array( $name => $m[ $n + 1 ] );
		}
		return $out;
	}

	/**
	 * The words of a point.
	 *
	 * @param string $id     Id.
	 * @param string $title  Title of the check.
	 * @param string $detail Detail of the check.
	 * @return array known, text, means, steps (text, do, free), sign, now, dark = nobody knows if it is fine, line.
	 */
	public static function look( $id, $title, $detail = '' ) {
		$rows = self::rows( $id );
		$row  = null;
		$has  = array();
		foreach ( $rows as $r ) {
			foreach ( $r['titles'] as $pattern ) {
				$fits = self::fits( $pattern, $title, $detail );
				if ( null !== $fits ) {
					$row = $r;
					$has = $fits;
					break 2;
				}
			}
		}
		if ( ! $row ) {
			// Another title. A row for a special case is never guessed.
			$row = current( wp_list_filter( $rows, array( 'special' => false ) ) );
		}
		if ( ! $row ) {
			return array( 'known' => false, 'text' => self::plain( $title ), 'means' => self::first( $detail ), 'steps' => array( array( 'text' => 'Ask ' . self::WHO . '.' ) ), 'sign' => false, 'now' => false, 'dark' => false, 'line' => '' );
		}
		$text = isset( $has['n'], $row['one'] ) && '1' === $has['n'] ? $row['one'] : $row['text'];
		foreach ( $has as $name => $value ) {
			$text = str_replace( '{' . $name . '}', $value, $text );
		}
		$steps = isset( $row['steps'] ) ? $row['steps'] : array();
		foreach ( $steps as $n => $step ) {
			$steps[ $n ]['text'] = str_replace( '{who}', self::WHO, $step['text'] );
		}
		return array(
			'known' => true,
			// The number is not in the title: the title says it better than a sentence with a hole.
			'text'  => preg_match( '~\{\w+\}~', $text ) ? self::plain( $title ) : ucfirst( $text ),
			'means' => $row['means'],
			'steps' => $steps,
			'sign'  => ! empty( $row['sign'] ),
			'now'   => ! empty( $row['now'] ),
			'dark'  => ! empty( $row['dark'] ),
			'line'  => isset( $row['line'] ) ? $row['line'] : '',
		);
	}

	/**
	 * The first sentence of what a check says itself, for a point that the table does not know.
	 *
	 * @param string $detail Detail.
	 * @return string
	 */
	private static function first( $detail ) {
		$detail = trim( self::plain( $detail ) );
		$first  = preg_match( '~^.+?[.!?](?=\s+[^\s\p{Ll}]|$)~su', $detail, $m ) ? $m[0] : $detail;
		return '' === $first || 200 < strlen( $first ) ? 'Open it to read more.' : $first;
	}

	/**
	 * Words of today in a technical text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain( $text ) {
		return strtr( $text, self::PLAIN );
	}

	/**
	 * What a button does, in one or two words. Without words of its own it has the title of its fix.
	 *
	 * @param string $fix Name of a fix.
	 * @return string
	 */
	public static function button( $fix ) {
		$all = GuardNgin_Fixes::all();
		$say = self::table( 'buttons' );
		// One for each removed plugin, and its name stands beside the button already: with it there is no room left on a phone.
		$slug = GuardNgin_Clean_List::slug( $fix );
		if ( ! isset( $say[ $fix ] ) && '' !== $slug && GuardNgin_Clean_List::WORKER !== $slug && ! GuardNgin_Clean_Moved::is( $slug ) ) {
			return 'Clean up';
		}
		return isset( $say[ $fix ] ) ? $say[ $fix ] : ( isset( $all[ $fix ] ) ? self::plain( $all[ $fix ]['title'] ) : 'Fix' );
	}

	/**
	 * The question in the pop-up before a fix. It says what happens, in one or two short sentences.
	 *
	 * @param string $fix   Name of a fix.
	 * @param string $own   Question that the point brings itself, in one line: it says something about this website.
	 * @param string $title Title of the point, for its number.
	 * @return array Names and values for the button: ask = title, text, yes = word on the button, red = it cannot be undone, care = the
	 *               keyboard begins at Cancel.
	 */
	public static function ask( $fix, $own = '', $title = '' ) {
		$all  = GuardNgin_Fixes::all();
		$row  = self::question( $fix );
		$n    = isset( $row['some'] ) && preg_match( '~(\d+)\D*$~', $title, $m ) ? (int) $m[1] : 0;
		$ask  = 1 === $n ? $row['one'] : ( $n ? str_replace( '{n}', $n, $row['some'] ) : $row['ask'] );
		$text = 1 < $n ? $row['texts'] : $row['text'];
		if ( empty( $row['all'] ) && empty( $row['red'] ) ) {
			// The title asks it already, at the start and at the end.
			$own  = self::plain( $own );
			$own  = trim( 0 === strpos( $own, $ask ) ? substr( $own, strlen( $ask ) ) : $own );
			$own  = trim( preg_replace( '~(?:^|(?<=[.!?]) )[^.!?]+\?$~', '', $own ) );
			$text = '' === $own ? $text : $own;
		}
		if ( ! empty( $all[ $fix ]['undo'] ) && false === strpos( $text, 'Undo' ) ) {
			$text .= ' Undo is in History.';
		}
		// What deletes something, or has no way back, is never the answer of somebody who only presses Enter.
		$care = ! empty( $row['red'] ) || empty( $all[ $fix ]['undo'] ) || preg_match( '~^(?:Delete|Remove)\b~', $ask );
		return array( 'ask' => $ask, 'text' => $text, 'yes' => $row['yes'] ) + ( empty( $row['red'] ) ? array() : array( 'red' => 1 ) ) + ( $care ? array( 'care' => 1 ) : array() );
	}

	/**
	 * The question in the pop-up before Undo.
	 *
	 * @param string $fix Name of a fix.
	 * @return array See ask().
	 */
	public static function back( $fix ) {
		$all = GuardNgin_Fixes::all();
		$row = self::question( $fix );
		return array( 'ask' => 'Undo this?', 'text' => isset( $row['back'] ) ? $row['back'] : ( isset( $all[ $fix ] ) ? '"' . $all[ $fix ]['title'] . '" is taken back.' : 'It is as before then.' ), 'yes' => 'Undo it' );
	}

	/**
	 * The words of a fix for its pop-up. One that the table does not know has its title.
	 *
	 * @param string $fix Name of a fix.
	 * @return array ask, text, yes, and what else the table has.
	 */
	private static function question( $fix ) {
		$all  = GuardNgin_Fixes::all();
		$say  = self::table( 'asks' );
		$slug = GuardNgin_Clean_List::slug( $fix );
		$key  = isset( $say[ $fix ] ) || '' === $slug ? $fix : ( GuardNgin_Clean_Moved::is( $slug ) ? 'clean-* (moved)' : 'clean-*' );
		if ( ! isset( $say[ $key ] ) ) {
			return array( 'ask' => isset( $all[ $fix ] ) ? $all[ $fix ]['title'] . '?' : 'Do this now?', 'text' => '', 'yes' => 'Yes' );
		}
		return array( 'ask' => '' === $slug ? $say[ $key ]['ask'] : str_replace( '{name}', GuardNgin_Clean_List::one( $slug )['name'], $say[ $key ]['ask'] ) ) + $say[ $key ];
	}

	/**
	 * Name of a part of the website on the page. On the command line it keeps the one of GuardNgin_Runner::modules().
	 *
	 * @param string $module Module.
	 * @return string
	 */
	public static function area( $module ) {
		$all  = GuardNgin_Runner::modules();
		$name = self::table( 'areas' );
		return isset( $name[ $module ] ) ? $name[ $module ] : ( isset( $all[ $module ] ) ? $all[ $module ] : $module );
	}
}
