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
	 * @param string $part rows, buttons or areas.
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
	 * @return array known, text, means, steps (text, do, free), sign, now, letter, line.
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
			return array( 'known' => false, 'text' => self::plain( $title ), 'means' => self::first( $detail ), 'steps' => array( array( 'text' => 'Ask ' . self::WHO . '.' ) ), 'sign' => false, 'now' => false, 'letter' => '', 'line' => '' );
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
			'known'  => true,
			// The number is not in the title: the title says it better than a sentence with a hole.
			'text'   => preg_match( '~\{\w+\}~', $text ) ? self::plain( $title ) : ucfirst( $text ),
			'means'  => $row['means'],
			'steps'  => $steps,
			'sign'   => ! empty( $row['sign'] ),
			'now'    => ! empty( $row['now'] ),
			'letter' => isset( $row['letter'] ) ? "Hello,\n\n" . str_replace( '{website}', home_url(), $row['letter'] ) . "\n\nThank you." : '',
			'line'   => isset( $row['line'] ) ? $row['line'] : '',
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
		return isset( $say[ $fix ] ) ? $say[ $fix ] : ( isset( $all[ $fix ] ) ? $all[ $fix ]['title'] : 'Fix' );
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
