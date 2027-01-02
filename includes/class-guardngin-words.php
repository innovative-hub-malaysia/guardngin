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

require_once __DIR__ . '/class-guardngin-results.php';

/**
 * Class GuardNgin_Words
 */
class GuardNgin_Words {

	/** When a person is needed: the button of GuardNgin_Help, never the name of a company. tests/make-words.php says it in the same words. */
	const US     = 'Press **Need help?** and tell us.';
	const US_NOW = 'Press **Need help?** now and tell us.';

	/** Older words inside the technical texts => the ones on this page. */
	const PLAIN = array(
		', not through WordPress' => ', from outside WordPress',
		'"This is known"'         => '"It is all right"',
		'"Email log"'             => '"Sent emails"',
		'"Signs of a hack"'       => '"Break-in check"',
		// lane look156. Who reads this owns the website. Versions before 1.5.6 saved it in other words, in History and in the last results.
		'the client'                          => 'this company',
		'The client'                          => 'This company',
		'after the client was told'           => 'and whoever reads its email must know about it',
		'the list to the client'              => 'the list to the person who answers enquiries',
		'ask the client if'                   => 'ask the person who answers enquiries if',
		'the client uses ManageWP on their own' => 'you use ManageWP yourself',
		'give them to the client'             => 'give them to the person who answers enquiries',
		'of a test never goes to the client'  => 'of a test never goes to your mailbox for real questions',
		'The client has these enquiries now'  => 'You have these enquiries now',
		'The client has the old enquiries now' => 'You have the old enquiries now',
		'the client knows'                    => 'you know',
		'The client is losing enquiries'      => 'You are losing enquiries',
		'The client may be losing enquiries'  => 'You may be losing enquiries',
		'The client gets no enquiries'        => 'You get no enquiries',
		'somebody of the team, or a hacker'   => 'a colleague, or a hacker',
		'Then tell the team.'                 => 'Then press "Need help?" and tell us.',
		'Tell the team, and do not'           => 'Press "Need help?" and tell us, and do not',
		', the team does it with a full copy of its own' => ', it can only go by hand, after a full copy',
		'the owner of the website decides'    => 'you decide',
		// Saved by versions before 1.5.3. Only whole parts of our own sentences: a page of the website can have this name in its title.
		'Innovative Hub does not use ManageWP any more' => 'ManageWP is not in use any more',
		'lost them: ask Innovative Hub first.' => 'lost them: press "Need help?" and ask us first.',
		'own copy, Innovative Hub does it with a full copy of its own' => 'own copy, it can only go by hand, after a full copy',
		'The copy stays. Ask Innovative Hub.' => 'The copy stays. Press "Need help?" and tell us.',
		'Tell the team of Innovative Hub.'    => 'Press "Need help?" and tell us.',
		'until Innovative Hub has moved them' => 'until they are moved',
	);

	/**
	 * The page says "image". The titles of the checks say "picture" as before: an ignored point is known by its title, and so are its words
	 * in the table and on the other side of a report. So they are not changed, and only said in another way where a person reads them. Whole
	 * parts of our own sentences, never the single word: a page, a file or a plugin of the website can have it in its name. Below them
	 * the sentences that older versions have saved in History. tests/test-image.php goes through the whole code.
	 */
	const IMAGE = array(
		'Picture files that are no pictures: '     => 'Image files that are no images: ',
		'The pictures in the media library are pictures' => 'The images in the media library are images',
		'No missing pictures in the pages'         => 'No missing images in the pages',
		'Pictures of which only the WebP copy is left: ' => 'Images of which only the WebP copy is left: ',
		'Old picture copies of LiteSpeed Cache: '  => 'Old image copies of LiteSpeed Cache: ',
		'also refuses the pictures in some folders' => 'also refuses the images in some folders',
		'http does not lead to https for pictures' => 'http does not lead to https for images',
		'The old pictures did not wait any longer' => 'The old images did not wait any longer',
		'New pictures are made smaller by '        => 'New images are made smaller by ',
		'New pictures get '                        => 'New images get ',
		'New pictures that '                       => 'New images that ',
		'Pictures without a WebP copy: '           => 'Images without a WebP copy: ',
		'Biggest picture: '                        => 'Biggest image: ',
		'The pictures could not be counted'        => 'The images could not be counted',
		' pictures in the media library have a WebP copy' => ' images in the media library have a WebP copy',
		' picture is left out: their author'       => ' image is left out: its author',
		' pictures are left out: their author'     => ' images are left out: their author',
		'opies of pictures wait'                   => 'opies of images wait',
		'Pictures are '                            => 'Images are ',
		'Pictures that '                           => 'Images that ',
		'with the first picture that can be used for a test' => 'with the first image that can be used for a test',
		'Browsers do not get WebP copies of the pictures yet' => 'Browsers do not get WebP copies of the images yet',
		'Old browsers get a WebP picture too'      => 'Old browsers get a WebP image too',
		'the timer of GuardNgin for new pictures'  => 'the timer of GuardNgin for new images',
		'The timer of GuardNgin for new pictures'  => 'The timer of GuardNgin for new images',
		'he sizes of one picture '                 => 'he sizes of one image ',
		// Saved by versions before 1.5.2.
		'Tested on the website with one picture.'  => 'Tested on the website with one image.',
		'are refused now, and pictures still open.' => 'are refused now, and images still open.',
		'Pictures and other files in uploads lead ' => 'Images and other files in uploads lead ',
		'Pictures and files of this website that a page asked for ' => 'Images and files of this website that a page asked for ',
		'another plugin works on the pictures.'    => 'another plugin works on the images.',
		'the old pictures of this website go on beside it' => 'the old images of this website go on beside it',
		'the picture of the website was '          => 'the saved state of the website was ',
		'an old picture of the website was '       => 'an old state of the website was ',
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
	 * The rows by id, made once from the table. It is as big as the table and never bigger, however many points there are.
	 *
	 * @var array of = the table it was made from, exact = id => rows, star = pattern => rows, the longest id first.
	 */
	private static $index = array( 'of' => null );

	/**
	 * Make the index, when the table is another one than before.
	 *
	 * @return array See $index.
	 */
	private static function index() {
		$all = self::table( 'rows' );
		if ( self::$index['of'] !== $all ) {
			$exact = array();
			$star  = array();
			foreach ( $all as $row ) {
				foreach ( $row['ids'] as $name ) {
					$base             = explode( ' (', $name )[0];
					$exact[ $base ][] = $row + array( 'special' => $base !== $name );
				}
			}
			foreach ( $exact as $base => $rows ) {
				if ( false !== strpos( $base, '*' ) ) {
					$star[ $base ] = $rows;
				}
			}
			uksort(
				$star,
				static function ( $a, $b ) {
					return strlen( $b ) - strlen( $a );
				}
			);
			self::$index = array( 'of' => $all, 'exact' => $exact, 'star' => array() );
			foreach ( $star as $base => $rows ) {
				self::$index['star'][ '~^' . str_replace( '\*', '.+', preg_quote( $base, '~' ) ) . '$~D' ] = $rows;
			}
		}
		return self::$index;
	}

	/**
	 * The rows for an id: the exact ones, or else the longest one with a star. "x (a)" is a row for a special case of x.
	 *
	 * @param string $id Id.
	 * @return array Rows, each with "special".
	 */
	private static function rows( $id ) {
		$index = self::index();
		if ( isset( $index['exact'][ $id ] ) ) {
			return $index['exact'][ $id ];
		}
		foreach ( $index['star'] as $pattern => $rows ) {
			if ( preg_match( $pattern, $id ) ) {
				return $rows;
			}
		}
		return array();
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
			// Another title. A row for a special case is never guessed, and neither is one that says that nobody could look: the same point
			// has good news or a number at other times.
			$row = current( array_filter( $rows, static function ( $r ) {
				return ! $r['special'] && empty( $r['dark'] );
			} ) );
		}
		if ( ! $row ) {
			return array( 'known' => false, 'text' => self::plain( $title ), 'means' => self::first( $detail ), 'steps' => array( array( 'text' => self::US ) ), 'sign' => false, 'now' => false, 'dark' => false, 'line' => '' );
		}
		$text = isset( $has['n'], $row['one'] ) && '1' === $has['n'] ? $row['one'] : $row['text'];
		foreach ( $has as $name => $value ) {
			$text = str_replace( '{' . $name . '}', $value, $text );
		}
		return array(
			'known' => true,
			// The number is not in the title: the title says it better than a sentence with a hole.
			'text'  => preg_match( '~\{\w+\}~', $text ) ? self::plain( $title ) : self::days( ucfirst( $text ) ),
			'means' => $row['means'],
			'steps' => isset( $row['steps'] ) ? $row['steps'] : array(),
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
		return self::days( self::image( strtr( $text, self::PLAIN ) ) );
	}

	/**
	 * lane 156: every day on the page is written in one way, "31 January 2027". The checks and the lines in History that are there already
	 * have "2027-01-31". Not in the name of a file, a folder or an address.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function days( $text ) {
		return (string) preg_replace_callback(
			'~(?<![\w./\\\\=-])(20\d\d)-(\d\d)-(\d\d)(?: (\d\d:\d\d)(?![\w:-]))?(?![\w/\\\\=-]|\.\w)~',
			static function ( $m ) {
				return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? wp_date( 'j F Y', gmmktime( 12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] ), new DateTimeZone( 'UTC' ) ) . ( isset( $m[4] ) ? ', ' . $m[4] : '' ) : $m[0];
			},
			$text
		);
	}

	/**
	 * Only "image" for "picture", see IMAGE. For the command line, where the titles are the ones of the checks.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function image( $text ) {
		return false === stripos( $text, 'picture' ) ? $text : preg_replace( '~(he sizes of \d+) pictures( are made| again and again)~', '$1 images$2', strtr( $text, self::IMAGE ) );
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
			if ( GuardNgin_Goes::whole( $slug ) ) {
				return 'redirection' === $slug ? 'Delete now' : self::plain( GuardNgin_Goes::title( $slug ) ); // lane 156
			}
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
		$say  = (array) self::table( 'asks' );
		$slug = GuardNgin_Clean_List::slug( $fix );
		$key  = isset( $say[ $fix ] ) || '' === $slug ? $fix : ( GuardNgin_Clean_Moved::is( $slug ) ? 'clean-* (moved)' : ( GuardNgin_Clean_List::WORKER !== $slug && GuardNgin_Goes::whole( $slug ) ? 'clean-* (whole)' : 'clean-*' ) );
		$key  = 0 === strpos( $fix, GuardNgin_Goes::FIX ) ? 'goes-keep-*' : $key; // lane 156
		if ( 'goes-keep-*' === $key ) {
			return array( 'ask' => isset( $all[ $fix ] ) ? self::plain( $all[ $fix ]['title'] ) . '?' : 'Keep it?' ) + $say[ $key ];
		}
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
		$all  = GuardNgin_Results::modules();
		$name = self::table( 'areas' );
		return isset( $name[ $module ] ) ? $name[ $module ] : ( isset( $all[ $module ] ) ? $all[ $module ] : $module );
	}
}
