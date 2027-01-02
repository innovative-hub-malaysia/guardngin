<?php
/**
 * The files of Google Fonts, before WP Rocket keeps them on the website itself.
 *
 * With that setting WP Rocket fetches every file of every font inside the request that makes the first page: on a real website 116 files and
 * 101 seconds (2027-01-01, WP Rocket 3.24.5). So GuardNgin fetches them first, with WP Rocket's own code, in small parts, and while the
 * setting is still off. The files stay in their folder when the setting changes and when the pages are cleared. Only the small CSS file for
 * each address goes then, and WP Rocket wants to ask Google for it again. So GuardNgin keeps that answer of Google next to the files.
 *
 * A page that nobody has looked at here can have other fonts, and WP Rocket can throw all files away (another theme, its own update). Then the
 * page keeps the address of Google, and the timer fetches the files: see GuardNgin_Standard_Timer::fonts(). No visitor waits for Google. Such
 * a page has its own files as soon as WP Rocket makes it new.
 *
 * A file counts only when it is a whole font, see whole(). One that is not goes away and is fetched again, and never more often than the
 * limits below allow. After that the page keeps the address of Google.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-clock.php';

/**
 * Class GuardNgin_Rocket_Fonts
 */
class GuardNgin_Rocket_Fonts {

	/** Seconds: after that no new file begins in this request. */
	const SOFT = 7;

	/** So many requests may bring nothing new, and so many there may be in all. */
	const TRIES = 3;
	const PARTS = 80;

	/** So many addresses can wait, and one that does not come has a rest of so many seconds. */
	const MOST = 20;
	const REST = 7 * DAY_IN_SECONDS;

	/** So many answers are kept. A theme can put the time into the address, and then every page has another one. */
	const KEPT = 50;

	/**
	 * WP Rocket's own class for these files.
	 *
	 * @return object|null Null = this version works in another way.
	 */
	private static function files() {
		$class = 'WP_Rocket\Engine\Media\Fonts\Filesystem';
		if ( ! defined( 'WP_ROCKET_CACHE_ROOT_PATH' ) || ! class_exists( $class ) ) {
			return null;
		}
		$own = new $class();
		return is_callable( array( $own, 'write_font_css' ) ) && is_callable( array( $own, 'hash_to_path' ) ) ? $own : null;
	}

	/**
	 * Its folder.
	 *
	 * @return string With a slash at the end.
	 */
	private static function dir() {
		return WP_ROCKET_CACHE_ROOT_PATH . 'fonts/' . get_current_blog_id() . '/google-fonts/';
	}

	/**
	 * The addresses at Google that a page asks for, exactly as they stand there: WP Rocket names its file after them.
	 *
	 * @param string $html Page.
	 * @return string[]
	 */
	public static function links( $html ) {
		$html = (string) preg_replace( '~<!--.*?-->~s', '', $html );
		preg_match_all( '~<link\b[^>]*?\shref\s*=\s*(["\'])(https?://fonts\.googleapis\.com/css2?\?[^"\'<>]+)\1[^>]*>~i', $html, $m );
		$not = array_filter( (array) apply_filters( 'rocket_exclude_locally_host_fonts', array() ), 'is_string' );
		$out = array();
		foreach ( $m[2] as $n => $url ) {
			foreach ( $not as $part ) {
				$part = (string) preg_replace( '~^(?:https?:)?(?://)?fonts\.googleapis\.com/css2?\?~i', '', $part );
				if ( '' !== $part && false !== stripos( $m[0][ $n ], $part ) ) {
					continue 2; // It stays at Google.
				}
			}
			$out[] = $url;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Fetch them, as far as this request allows.
	 *
	 * @param array|null $s State, changed here. Null = begin. Afterwards links = address => 1 when all its files are here.
	 * @return string Empty = all files are here, or no page needs one. wait = go on in another request. Else why not.
	 */
	public static function fetch( &$s ) {
		$from = GuardNgin_Htaccess::now();
		$past = static function () use ( $from ) {
			return GuardNgin_Htaccess::now() - $from;
		};
		$s = is_array( $s ) ? $s : array( 'pages' => array_values( GuardNgin_Tools::sample_pages() ), 'links' => array(), 'left' => null, 'no' => 0, 'parts' => 0 );
		if ( ++$s['parts'] > self::PARTS ) {
			return self::later( $s );
		}
		$read = (bool) $s['pages'];
		while ( $s['pages'] ) {
			if ( $past() > self::SOFT ) {
				return 'wait';
			}
			$r = GuardNgin_Tools::get( $s['pages'][0], array( 'timeout' => 10, 'redirection' => 2 ) );
			if ( ! $r['code'] || 429 === $r['code'] || $r['code'] >= 500 ) {
				// Only busy, perhaps. Without an answer nobody knows which fonts this page has, and that is not the same as none.
				return ++$s['no'] < self::TRIES ? 'wait' : self::later( $s );
			}
			$s['no']     = 0;
			$s['links'] += array_fill_keys( self::links( $r['body'] ), 0 );
			array_shift( $s['pages'] );
		}
		if ( ! array_filter( $s['links'], static function ( $done ) {
			return ! $done;
		} ) ) {
			return '';
		}
		$files = self::files();
		if ( ! $files ) {
			return 'This version of WP Rocket fetches Google Fonts in another way.';
		}
		if ( $read ) {
			return 'wait'; // Each part that fetches files gets a request of its own.
		}
		foreach ( $s['links'] as $url => $done ) {
			if ( $done ) {
				continue;
			}
			if ( $past() > self::SOFT ) {
				return 'wait';
			}
			$first                            = true;
			$said                             = array();
			GuardNgin_Standard_Timer::$fonts = static function ( $at ) use ( $past, &$first ) {
				if ( false !== stripos( $at, '//fonts.googleapis.com/' ) ) {
					return true;
				}
				$may   = $first || $past() < self::SOFT; // One in every request, or it never ends.
				$first = false;
				return $may;
			};
			$hear = static function ( $r, $context = '', $class = '', $args = array(), $at = '' ) use ( &$said ) {
				if ( ! is_wp_error( $r ) && false !== stripos( $at, '//fonts.googleapis.com/' ) && 200 === wp_remote_retrieve_response_code( $r ) ) {
					$said[ $at ] = wp_remote_retrieve_body( $r );
					self::sweep( $said[ $at ] ); // Before WP Rocket looks which files are there.
				}
			};
			$look = static function ( $r, $args = array(), $at = '' ) {
				$is = ! is_wp_error( $r ) && false !== stripos( $at, '//fonts.gstatic.com/' ) && 200 === wp_remote_retrieve_response_code( $r );
				return $is && ! self::is_font( (string) wp_remote_retrieve_body( $r ) ) ? new WP_Error( 'guardngin_fonts', 'That is no whole font.' ) : $r;
			};
			add_action( 'http_api_debug', $hear, 10, 5 );
			add_filter( 'http_response', $look, 10, 3 );
			try {
				$css  = self::dir() . 'css/' . $files->hash_to_path( md5( $url ) ) . '.css';
				$left = $files->write_font_css( $url, 'google-fonts' ) ? self::left( $css ) : null;
			} finally {
				GuardNgin_Standard_Timer::$fonts = null;
				remove_action( 'http_api_debug', $hear, 10 );
				remove_filter( 'http_response', $look, 10 );
			}
			if ( $left && self::sweep( implode( ' ', $said ) ) ) {
				wp_delete_file( $css ); // A full disk, for example. This CSS would send visitors to a font that is not there.
			}
			if ( 0 === $left && self::keep( $said ) ) {
				$s['links'][ $url ] = 1;
				$s['left']          = null;
				$s['no']            = 0;
				continue;
			}
			$s['no']   = null !== $left && ( null === $s['left'] || $left < $s['left'] ) ? 0 : $s['no'] + 1;
			$s['left'] = null === $left ? $s['left'] : $left;
			return $s['no'] < self::TRIES ? 'wait' : self::later( $s );
		}
		return $past() > 2 ? 'wait' : ''; // The change and its test get a request of their own.
	}

	/**
	 * Keep what Google has said.
	 *
	 * @param array $said Address => CSS.
	 * @return bool Is it there?
	 */
	private static function keep( $said ) {
		$dir = self::dir() . 'guardngin/';
		if ( ! $said || ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$old = array();
		foreach ( GuardNgin_Sight::names( $dir ) as $name ) {
			$old[ $dir . $name ] = (int) GuardNgin_Sight::ask( 'filemtime', $dir . $name );
		}
		asort( $old );
		foreach ( $said as $url => $css ) {
			$file = self::file( $url );
			if ( ! isset( $old[ $file ] ) && count( $old ) >= self::KEPT ) {
				if ( reset( $old ) > time() - 30 * DAY_IN_SECONDS ) {
					return false;
				}
				wp_delete_file( key( $old ) );
				array_shift( $old );
			}
			// In one step: a page can read it in this moment.
			if ( strlen( $css ) !== GuardNgin_Sight::ask( 'file_put_contents', $dir . 'new', $css ) || ! GuardNgin_Sight::ask( 'rename', $dir . 'new', $file ) ) {
				return false;
			}
			$old[ $file ] = time();
		}
		return true;
	}

	/**
	 * Where the answer of Google to an address is kept.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function file( $url ) {
		return self::dir() . 'guardngin/' . md5( $url ) . '.css';
	}

	/**
	 * WP Rocket wants to ask Google while a page is made.
	 *
	 * @param string $url Address.
	 * @return string What Google would say. Empty = not every file of it is here. Then the timer fetches them.
	 */
	public static function ask( $url ) {
		if ( ! defined( 'WP_ROCKET_CACHE_ROOT_PATH' ) || false === stripos( $url, '//fonts.googleapis.com/' ) ) {
			return '';
		}
		$css = GuardNgin_Sight::aside(
			static function () use ( $url ) {
				$css = (string) GuardNgin_Sight::ask( 'file_get_contents', self::file( $url ) );
				foreach ( self::names( $css ) as $name ) {
					if ( ! self::here( self::dir() . 'fonts' . $name ) ) {
						return '';
					}
				}
				return $css;
			}
		);
		'' === $css && self::want( $url );
		return $css;
	}

	/**
	 * A page needed this address. Only the address is kept, not the page.
	 *
	 * @param string $url Address.
	 */
	private static function want( $url ) {
		if ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) {
			return;
		}
		$all = self::wanted();
		if ( ! isset( $all[ $url ] ) ) {
			if ( count( $all ) >= self::MOST || strlen( $url ) > 2000 ) {
				return;
			}
			$all[ $url ] = array( 'bad' => 0, 'dead' => 0, 'work' => null );
			update_option( GuardNgin_Standard_Timer::FONTS, $all, false );
		}
		if ( ! $all[ $url ]['bad'] && ! wp_next_scheduled( GuardNgin_Standard_Timer::FONTS ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, GuardNgin_Standard_Timer::FONTS ); // The next pages can need more of them.
		}
	}

	/**
	 * The addresses that pages needed, without those whose rest is over.
	 *
	 * @return array Address => bad = when it did not come, 0 = it waits. dead = PHP was killed so many times with it. work = see fetch().
	 */
	private static function wanted() {
		require_once __DIR__ . '/class-guardngin-lock.php'; // Not there in the request of a visitor.
		$all = GuardNgin_Lock::fresh( GuardNgin_Standard_Timer::FONTS, array() );
		return array_filter(
			is_array( $all ) ? $all : array(),
			static function ( $one ) {
				return isset( $one['bad'], $one['dead'] ) && ( ! $one['bad'] || $one['bad'] > time() - self::REST );
			}
		);
	}

	/**
	 * The timer: fetch a part of what the pages needed.
	 *
	 * @return int Seconds until the next part. 0 = nothing waits.
	 */
	public static function go_on() {
		$wait = static function () {
			return array_filter(
				self::wanted(),
				static function ( $one ) {
					return ! $one['bad'];
				}
			);
		};
		$all  = $wait();
		if ( ! $all ) {
			return 0;
		}
		$url = (string) key( $all );
		$one = $all[ $url ];
		$set = static function ( $new ) use ( $url ) {
			$all = self::wanted(); // A page can have added one in the meantime.
			if ( $new ) {
				$all[ $url ] = $new;
			} else {
				unset( $all[ $url ] );
			}
			update_option( GuardNgin_Standard_Timer::FONTS, $all, false );
		};
		if ( $one['dead'] >= self::TRIES ) {
			$why = 'dead';
		} else {
			$set( array( 'dead' => $one['dead'] + 1 ) + $one ); // Before the work: PHP can be killed in it.
			$work = isset( $one['work'] ) ? $one['work'] : array( 'pages' => array(), 'links' => array( $url => 0 ), 'left' => null, 'no' => 0, 'parts' => 0 );
			$why  = self::fetch( $work );
		}
		if ( 'wait' === $why ) {
			$set( array( 'bad' => 0, 'dead' => 0, 'work' => $work ) );
		} else {
			$set( '' === $why ? null : array( 'bad' => time(), 'dead' => 0, 'work' => null ) );
		}
		return $wait() ? GuardNgin_Clock::BREATH : 0;
	}

	/**
	 * It did not work this time. Another night begins again; what is here stays.
	 *
	 * @param array|null $s State.
	 * @return string
	 */
	private static function later( &$s ) {
		$s = null;
		return GuardNgin_Standard::FONTS;
	}

	/**
	 * The files that an answer of Google names.
	 *
	 * @param string $css CSS.
	 * @return string[] Each with a slash before it.
	 */
	private static function names( $css ) {
		preg_match_all( '~url\(\s*["\']?https?://fonts\.gstatic\.com(/[^)"\'?\s]+\.(?:woff2?|ttf|otf|eot))\b~i', $css, $m );
		return array_unique( $m[1] );
	}

	/**
	 * Take away the files that are no whole font. WP Rocket only looks whether there is a file, so it would never fetch them again.
	 *
	 * @param string $css Answer of Google.
	 * @return int So many.
	 */
	private static function sweep( $css ) {
		clearstatcache();
		$n = 0;
		foreach ( self::names( $css ) as $name ) {
			$at = self::dir() . 'fonts' . $name;
			if ( false === strpos( $name, '..' ) && GuardNgin_Sight::is_file( $at ) && false === self::here( $at ) ) {
				wp_delete_file( $at );
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Is this file a whole font?
	 *
	 * @param string $file File.
	 * @return bool|null Null = nobody can read it.
	 */
	private static function here( $file ) {
		$size = (int) GuardNgin_Sight::ask( 'filesize', $file );
		$read = static function ( $at, $n ) use ( $file ) {
			return (string) GuardNgin_Sight::ask( 'file_get_contents', $file, false, null, $at, $n );
		};
		return $size && '' === $read( 0, 1 ) ? null : self::whole( $size, $read );
	}

	/**
	 * The same for an answer.
	 *
	 * @param string $body What came.
	 * @return bool
	 */
	private static function is_font( $body ) {
		return self::whole(
			strlen( $body ),
			static function ( $at, $n ) use ( $body ) {
				return (string) substr( $body, $at, $n );
			}
		);
	}

	/**
	 * Is it a whole font, from the first byte to the last? WP Rocket looks at the first four bytes of an answer and at nothing later. So an
	 * error page, or a file that was cut because PHP was killed or the disk was full, would stay for good.
	 *
	 * Every kind says itself how long it is. These are all that WP Rocket saves: WOFF2, WOFF, TrueType, OpenType, a collection, EOT.
	 *
	 * @param int      $size Bytes.
	 * @param callable $read Gives a part as a text: from where, how many bytes.
	 * @return bool
	 */
	private static function whole( $size, $read ) {
		if ( $size < 44 ) {
			return false; // The shortest head.
		}
		$number = static function ( $at, $n = 4 ) use ( $read ) {
			return (int) hexdec( bin2hex( $read( $at, $n ) ) );
		};
		// TrueType and OpenType: a list of tables, each with its place and its length.
		$tables = static function ( $at ) use ( $read, $number, $size ) {
			$n    = $at < $size - 12 ? $number( $at + 4, 2 ) : 0;
			$list = $n ? $read( $at + 12, 16 * $n ) : '';
			if ( ! $n || strlen( $list ) !== 16 * $n ) {
				return false;
			}
			foreach ( str_split( $list, 16 ) as $one ) {
				$is = unpack( 'Nfrom/Nlong', substr( $one, 8 ) );
				if ( $is['from'] + $is['long'] > $size ) {
					return false;
				}
			}
			return true;
		};
		$head = $read( 0, 36 );
		$kind = substr( $head, 0, 4 );
		if ( 'wOF2' === $kind || 'wOFF' === $kind ) {
			return $number( 8 ) === $size;
		}
		if ( in_array( $kind, array( "\x00\x01\x00\x00", 'true', 'OTTO' ), true ) ) {
			return $tables( 0 );
		}
		if ( 'ttcf' === $kind ) {
			for ( $i = 0, $n = min( 64, $number( 8 ) ); $i < $n; $i++ ) {
				if ( ! $tables( $number( 12 + 4 * $i ) ) ) {
					return false;
				}
			}
			return $n > 0;
		}
		return 'LP' === substr( $head, 34, 2 ) && unpack( 'V', $head )[1] === $size; // EOT has nothing at its beginning but its length.
	}

	/**
	 * How many files of such a CSS file are not here?
	 *
	 * @param string $file The CSS file that WP Rocket has made.
	 * @return int|null Null = it cannot be read.
	 */
	private static function left( $file ) {
		clearstatcache();
		$css = (string) GuardNgin_Htaccess::read( $file );
		if ( false === stripos( $css, '@font-face' ) ) {
			return null;
		}
		// An address without the name of a font file always stays at Google: WP Rocket cannot keep such a one.
		$left = preg_match_all( '~url\(\s*["\']?https?://fonts\.gstatic\.com/[^)"\'?]+\.(?:woff2?|ttf|otf|eot)\b~i', $css );
		preg_match_all( '~/google-fonts/fonts(/[A-Za-z0-9._/-]+)~', $css, $m );
		foreach ( array_unique( $m[1] ) as $name ) {
			$left += self::here( self::dir() . 'fonts' . $name ) ? 0 : 1;
		}
		return $left;
	}

	/**
	 * The setting is on, and the pages were opened: do their fonts come from the website itself? A page that nobody has opened here can have
	 * other fonts, and a visitor can be there first: that one says nothing about these.
	 *
	 * @param array $links Addresses at Google that the pages had before.
	 * @return bool
	 */
	public static function good( $links ) {
		$files = $links ? self::files() : null;
		if ( ! $files ) {
			return ! $links;
		}
		$known = false;
		foreach ( $links as $url ) {
			// The same address, written in the ways of HTML. WP Rocket names its file after what stands there.
			$url = html_entity_decode( $url, ENT_QUOTES );
			foreach ( array( $url, str_replace( '&', '&amp;', $url ), str_replace( '&', '&#038;', $url ) ) as $as ) {
				$at = self::dir() . 'css/' . $files->hash_to_path( md5( $as ) ) . '.css';
				if ( GuardNgin_Sight::is_file( $at ) ) {
					$known = true;
					if ( 0 !== self::left( $at ) ) {
						return false;
					}
				}
			}
		}
		if ( $known || ! is_dir( self::dir() . 'css' ) ) {
			return $known;
		}
		// Another address than before, for example because WP Rocket has put two of them together.
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( self::dir() . 'css', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( '.css' === substr( (string) $file, -4 ) && 0 === self::left( (string) $file ) ) {
				return true;
			}
		}
		return false;
	}
}
