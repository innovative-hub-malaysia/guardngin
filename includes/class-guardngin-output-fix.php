<?php
/**
 * Turns the switches of GuardNgin_Output on, looks at the website before and after, and takes back what did not work.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-text.php';
require_once __DIR__ . '/class-guardngin-output.php';
// lane zoom.
require_once __DIR__ . '/class-guardngin-output-access.php';
require_once __DIR__ . '/class-guardngin-output-robot.php';
require_once __DIR__ . '/class-guardngin-output-gone.php';
require_once __DIR__ . '/class-guardngin-output-look.php';

/**
 * Class GuardNgin_Output_Fix
 */
class GuardNgin_Output_Fix {

	/**
	 * Load the files of this website over https: only when http is not used any more, and these files are there over https.
	 *
	 * @return array For GuardNgin_Fixes.
	 */
	public static function https() {
		// lane slow: every question is a step, so that a slow website has all the time that it needs. See GuardNgin_Steps.
		return GuardNgin_Htaccess::work(
			'https-files',
			static function () {
				$item = GuardNgin_Steps::step(
					'where',
					static function () {
						$item = self::item( 'content-http' );
						return array( 'files' => array_slice( isset( $item['files'] ) ? (array) $item['files'] : array(), 0, 10 ), 'pages' => array_slice( isset( $item['pages'] ) ? (array) $item['pages'] : array(), 0, 3 ) );
					}
				);
				if ( 0 !== strpos( home_url(), 'https://' ) ) {
					return self::no( 'The address of the website is not https. Nothing was changed.' );
				}
				$r = GuardNgin_Steps::ask(
					set_url_scheme( home_url( '/' ), 'http' ),
					static function ( $r ) {
						return $r['code'] >= 300 && $r['code'] < 400 && 0 === stripos( isset( $r['headers']['location'] ) ? (string) current( (array) $r['headers']['location'] ) : '', 'https://' );
					},
					array( 'redirection' => 0 )
				);
				if ( ! $r['say'] ) {
					return self::no( 'The website does not send its visitors from http to https. Nothing was changed.', $r );
				}
				foreach ( $item['files'] as $file ) {
					$small = array( 'timeout' => 6, 'limit_response_size' => 2048, 'redirection' => 0 );
					$safe  = GuardNgin_Steps::ask( (string) preg_replace( '~^http://' . GuardNgin_Output::own() . '~i', 'https://' . GuardNgin_Output::host(), $file ), null, $small );
					// Missing in both is another point.
					if ( ! in_array( $safe['code'], array( 200, 206 ), true ) && ( ! $safe['code'] || in_array( GuardNgin_Steps::ask( $file, null, $small )['code'], array( 200, 206 ), true ) ) ) {
						return self::no( 'This file does not open over https: ' . GuardNgin_Text::short( $file ) . '. Nothing was changed.', $safe );
					}
				}
				return self::turn_on( 'https', '1', $item['pages'] );
			}
		);
	}

	/**
	 * The first part of the home page without its animation.
	 *
	 * @return array For GuardNgin_Fixes.
	 */
	public static function start_still() {
		return GuardNgin_Htaccess::work(
			'still-start',
			static function () {
				$page = GuardNgin_Steps::step(
					'where',
					static function () {
						return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
					}
				);
				return $page ? self::turn_on( 'still', (string) $page ) : array( 'ok' => false, 'message' => 'The home page is not a page of its own. Nothing was changed.' );
			}
		);
	}

	/**
	 * Videos are loaded when somebody plays them.
	 *
	 * @return array For GuardNgin_Fixes.
	 */
	public static function later() {
		return GuardNgin_Htaccess::work(
			'videos-later',
			static function () {
				$pages = GuardNgin_Steps::step(
					'where',
					static function () {
						$item = self::item( 'content-videos' );
						return array_slice( isset( $item['pages'] ) ? (array) $item['pages'] : array(), 0, 3 );
					}
				);
				return self::turn_on( 'videos', '1', $pages );
			}
		);
	}

	/**
	 * Larger letters with two fingers, and names for screen readers.
	 *
	 * @return array For GuardNgin_Fixes.
	 */
	public static function access() { // lane zoom.
		return GuardNgin_Htaccess::work(
			'access-help',
			static function () {
				$pages = GuardNgin_Steps::step(
					'where',
					static function () {
						$pages = GuardNgin_Output_Look::pages();
						return array_slice( $pages ? $pages : array_values( GuardNgin_Tools::sample_pages() ), 0, 3 );
					}
				);
				return self::turn_on( 'access', '', $pages ); // The home page says which value, see turn_on().
			}
		);
	}

	/**
	 * Divi does not load the spam check of Google, because no form uses it.
	 *
	 * @return array For GuardNgin_Fixes.
	 */
	public static function robot() { // lane zoom.
		return GuardNgin_Htaccess::work(
			'robot-off',
			static function () {
				$free = GuardNgin_Steps::step(
					'where',
					static function () {
						$free = GuardNgin_Output_Robot::free();
						return $free ? array_slice( array_merge( GuardNgin_Output_Look::pages(), $free['forms'] ), 0, 3 ) : $free;
					}
				);
				if ( ! is_array( $free ) ) {
					return array( 'ok' => false, 'message' => ( false === $free ? 'A form of this website uses the spam check of Google, or it is not clear if one does.' : 'GuardNgin could not look at all forms.' ) . ' Nothing was changed.', 'later' => true );
				}
				return self::turn_on( 'robot', '1', $free );
			}
		);
	}

	/**
	 * A point of the last check.
	 *
	 * @param string $id Point.
	 * @return array Empty when it is not there.
	 */
	private static function item( $id ) {
		$item = array();
		foreach ( GuardNgin_Results::results() as $r ) {
			foreach ( $r['items'] as $i ) {
				$item = $id === $i['id'] ? $i : $item;
			}
		}
		return $item;
	}

	/**
	 * It did not work. lane slow: when the reason is a question without an answer, that says nothing about the website, and the next night
	 * tries it again: GuardNgin_Fixes::close().
	 *
	 * @param string $message What a person reads.
	 * @param array  $r       The last answer, see GuardNgin_Steps::ask().
	 * @return array For GuardNgin_Fixes.
	 */
	private static function no( $message, $r = array( 'code' => 200 ) ) {
		GuardNgin_Pace::$silent = GuardNgin_Pace::$silent || ( ! $r['code'] && $r['slow'] );
		return array( 'ok' => false, 'message' => $message, 'later' => true ) + ( $r['code'] ? array() : array( 'unsure' => true ) );
	}

	/**
	 * What is wrong in this page that the switch repairs?
	 *
	 * @param string $what  Switch.
	 * @param string $html  Page.
	 * @param string $value Value of the switch.
	 * @return int How often.
	 */
	public static function left( $what, $html, $value = '1' ) {
		// lane zoom.
		if ( 'access' === $what ) {
			return count( GuardNgin_Output_Access::edits( $html, '2' !== $value ) );
		}
		if ( 'robot' === $what ) {
			return (int) GuardNgin_Output_Robot::is_idle( $html );
		}
		if ( 'still' === $what ) {
			// Only parts of the page. The styles of Divi have this name too, sometimes in the page and sometimes in a file.
			return (int) preg_match_all( '~\sclass\s*=\s*(?:["\'][^"\']*)?\bet_animated\b~i', $html );
		}
		return 'https' === $what ? count( GuardNgin_Output::plain( $html )['own'] ) : GuardNgin_Output::waiting( $html );
	}

	/**
	 * Open a page as a visitor, never from a page cache, and keep only what is compared before and after.
	 *
	 * @param string $what Switch.
	 * @param string $url  Address.
	 * @return array See GuardNgin_Steps::ask(). say: left = value of the switch => see left(), long = bytes, end = is its end there,
	 *               tags, fields, may = see GuardNgin_Output_Access::may().
	 */
	private static function open( $what, $url ) {
		return GuardNgin_Steps::ask(
			add_query_arg( 'guardngin-look', wp_generate_password( 8, false ), $url ),
			static function ( $r ) use ( $what ) {
				$rule = isset( $r['headers']['content-security-policy'] ) ? implode( ',', (array) $r['headers']['content-security-policy'] ) : '';
				return array(
					'left'   => array( '1' => self::left( $what, $r['body'] ) ) + ( 'access' === $what ? array( '2' => self::left( $what, $r['body'], '2' ) ) : array() ),
					'long'   => strlen( $r['body'] ),
					'end'    => false !== stripos( $r['body'], '</html>' ),
					'tags'   => substr_count( $r['body'], '<' ),
					'fields' => (int) preg_match_all( '~<(?:form|input|textarea|select)\b~i', $r['body'] ),
					'may'    => 'access' !== $what || GuardNgin_Output_Access::may( $rule ),
				);
			}
		);
	}

	/**
	 * Turn it on, and look at the pages before and after. In a work of GuardNgin_Steps: nothing outside a step may be different in the next
	 * request.
	 *
	 * @param string $what  Switch.
	 * @param string $value Its new value. Empty = 1, or 2 when the website forbids small scripts in its pages.
	 * @param array  $pages Pages on which it was seen, the first two are opened, and the home page.
	 * @return array For GuardNgin_Fixes.
	 */
	private static function turn_on( $what, $value, $pages = array() ) {
		$option = GuardNgin_Output::SWITCHES[ $what ];
		// Another request can have done it a moment ago, and this one still remembers the time before.
		$was = GuardNgin_Steps::step(
			'was',
			static function () use ( $option ) {
				return GuardNgin_Lock::fresh( $option, '' );
			}
		);
		$before = array();
		$n      = 0;
		foreach ( array_slice( array_unique( array_merge( array( home_url( '/' ) ), $pages ) ), 0, 3 ) as $url ) {
			$r = self::open( $what, $url );
			if ( 200 !== $r['code'] ) {
				return self::no( 'The website ' . $r['answer'] . ' before the change. Nothing was changed.', $r );
			}
			$value          = '' === $value ? ( $r['say']['may'] ? '1' : '2' ) : $value;
			$before[ $url ] = $r['say'];
			$n             += $r['say']['left'][ self::as_value( $what, $value ) ];
		}
		if ( ! $n ) {
			if ( (string) $was === $value ) {
				GuardNgin_Output::fresh();
				return array( 'ok' => true, 'message' => 'This was done already. Only saved pages were still old, so they were deleted. They come back by themselves.', 'quiet' => true );
			}
			return self::no( 'GuardNgin opened the pages, and there was nothing to repair any more. Nothing was changed.' );
		}
		if ( (string) $was === $value ) {
			return self::no( 'GuardNgin does this since an earlier fix, but the page still shows it. So something else makes it.' );
		}
		$old = array( $option => $was );
		$new = array( $option => $value );
		$not = GuardNgin_Steps::change(
			$old,
			$new,
			static function () use ( $option, $value ) {
				update_option( $option, $value, true );
			}
		);
		if ( $not ) {
			return self::no( 'seldom' === $not ? GuardNgin_Htaccess::SELDOM : 'The database did not keep the note for Undo. Nothing was changed.' );
		}
		return self::proven( $what, $old, $new, $before );
	}

	/**
	 * The value for left(): only the one for screen readers has two.
	 *
	 * @param string $what  Switch.
	 * @param string $value Value of the switch.
	 * @return string
	 */
	private static function as_value( $what, $value ) {
		return 'access' === $what && '2' === $value ? '2' : '1';
	}

	/**
	 * Is the website as good as before, and is the thing repaired? No = the old value comes back.
	 *
	 * @param string $what   Switch.
	 * @param array  $old    Option => value before.
	 * @param array  $new    Option => value now.
	 * @param array  $before Address => what open() kept of it before the change. Empty = nothing is known.
	 * @return array For GuardNgin_Fixes.
	 */
	private static function proven( $what, $old, $new, $before ) {
		$why   = '';
		$had   = 0;
		$has   = 0;
		$value = self::as_value( $what, (string) current( $new ) );
		foreach ( $before as $url => $b ) {
			$r = self::open( $what, $url );
			$p = $r['say'];
			if ( 200 !== $r['code'] ) {
				$why = 'The website ' . $r['answer'] . ' after the change.';
			} elseif ( $b && ( $p['long'] <= 0.9 * $b['long'] || ( $b['end'] && ! $p['end'] ) ) ) {
				$why = 'A page was not complete after the change.';
			} elseif ( $b && 'access' === $what && ! self::same( $b, $p ) && ! self::same( $b, self::open( $what, $url )['say'] ) ) { // A page that differs by itself gets a second chance.
				$why = 'A form or the rest of a page was not the same after the change.'; // lane zoom
			}
			if ( $why ) {
				break; // lane slow: the other pages say nothing new, and the old value comes back at once.
			}
			$had += $b ? $b['left']['1'] : 0;
			$has += $p['left'][ $value ];
		}
		// The rest of the home page keeps its animations.
		if ( ! $why && ( 'still' === $what ? $had && $has >= $had : $has ) ) {
			$why = 'The pages did not change as they should.';
		}
		if ( $why ) {
			update_option( key( $old ), current( $old ) );
			return self::no( $why . ' The old value is back.', $r );
		}
		$say = array(
			'https'  => 'Images and files of this website that a page asked for without https are loaded with https now. GuardNgin changes only what visitors get. The pages and settings stay as they are.',
			'still'  => 'The first part of the home page appears at once now. The page itself was not changed, and the rest of it keeps its animations.',
			'videos' => 'Videos that wait for a click are loaded when somebody plays them. The pages themselves were not changed.',
			// lane zoom.
			'access' => ( '2' === current( $new ) ? '' : 'Visitors can make every page larger with two fingers on a phone now. ' ) . 'Screen readers, which read a page aloud, find the main part of a page and say the names of buttons and links that show only an image. Nobody else sees a difference, and the pages themselves were not changed.',
			'robot'  => 'Pages with a form do not load the spam check of Google (reCAPTCHA) any more, because no form uses it. So they open faster. The key in Divi stays. When somebody turns the check on in a form, Divi loads it again at once.',
		);
		// lane 155: the page cache of this website is emptied at the end of the round, so there is nothing to say about it.
		// lane slow: it is proven already, so this is asked only when there is time for it.
		$r     = GuardNgin_Once::is_coming() || GuardNgin_Job::left() < GuardNgin_Pace::need() ? array( 'code' => 0 ) : GuardNgin_Tools::get( home_url( '/' ) );
		$cache = 200 === $r['code'] && 'still' !== $what && self::left( $what, $r['body'], (string) current( $new ) ) ? ' Some saved pages are still old. They change when the page cache is cleared the next time.' : '';
		return array( 'ok' => true, 'message' => $say[ $what ] . $cache, 'old' => $old, 'new' => $new );
	}

	/**
	 * Is it the same page, apart from what GuardNgin writes into it? Words and pictures may differ: many pages show others every time.
	 *
	 * @param array      $old What open() kept of it before.
	 * @param array|null $new The same now.
	 * @return bool
	 */
	private static function same( $old, $new ) { // lane zoom.
		return $new && $old['fields'] === $new['fields'] && abs( $new['tags'] - $old['tags'] ) <= 10 + $old['tags'] / 10;
	}

	/**
	 * PHP was stopped after the change: look at the home page now, or take the change back.
	 *
	 * @param array $old  Option => value before.
	 * @param array $new  Option => value of the fix.
	 * @param bool  $back No test any more, only back.
	 * @return array For GuardNgin_Fixes.
	 */
	public static function finish( $old, $new, $back ) {
		$option = key( $new );
		if ( $back ) {
			update_option( $option, current( $old ) );
			return array( 'ok' => false, 'message' => 'The test stopped every time, so the old value is back.', 'later' => true );
		}
		if ( (string) get_option( $option ) !== (string) current( $new ) ) {
			update_option( $option, current( $new ), true );
		} else {
			// The saved pages can still be the old ones.
			GuardNgin_Output::fresh();
		}
		return self::proven( (string) array_search( $option, GuardNgin_Output::SWITCHES, true ), $old, $new, array( home_url( '/' ) => array() ) );
	}
}
