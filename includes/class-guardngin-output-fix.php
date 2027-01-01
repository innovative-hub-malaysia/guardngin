<?php
/**
 * Turns the switches of GuardNgin_Output on, looks at the website before and after, and takes back what did not work.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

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
		$t    = 'GuardNgin_Tools';
		$item = array();
		foreach ( GuardNgin_Runner::results() as $r ) {
			foreach ( $r['items'] as $i ) {
				$item = 'content-http' === $i['id'] ? $i : $item;
			}
		}
		$no = static function ( $message ) {
			return array( 'ok' => false, 'message' => $message . ' Nothing was changed.', 'later' => true );
		};
		if ( 0 !== strpos( home_url(), 'https://' ) ) {
			return $no( 'The address of the website is not https.' );
		}
		$r  = $t::get( set_url_scheme( home_url( '/' ), 'http' ), array( 'redirection' => 0 ) );
		$to = isset( $r['headers']['location'] ) ? (string) current( (array) $r['headers']['location'] ) : '';
		if ( $r['code'] < 300 || $r['code'] >= 400 || 0 !== stripos( $to, 'https://' ) ) {
			return $no( 'The website does not send its visitors from http to https.' );
		}
		foreach ( array_slice( isset( $item['files'] ) ? (array) $item['files'] : array(), 0, 10 ) as $file ) {
			$small = array( 'timeout' => 6, 'limit_response_size' => 2048, 'redirection' => 0 );
			$safe  = $t::get( (string) preg_replace( '~^http://' . GuardNgin_Output::own() . '~i', 'https://' . GuardNgin_Output::host(), $file ), $small );
			// Missing in both is another point.
			if ( ! in_array( $safe['code'], array( 200, 206 ), true ) && ( ! $safe['code'] || in_array( $t::get( $file, $small )['code'], array( 200, 206 ), true ) ) ) {
				return $no( 'This file does not open over https: ' . GuardNgin_Text::short( $file ) . '.' );
			}
		}
		return self::turn_on( 'https', '1', isset( $item['pages'] ) ? (array) $item['pages'] : array() );
	}

	/**
	 * The first part of the home page without its animation.
	 *
	 * @return array For GuardNgin_Fixes.
	 */
	public static function start_still() {
		$page = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		return $page ? self::turn_on( 'still', (string) $page ) : array( 'ok' => false, 'message' => 'The home page is not a page of its own. Nothing was changed.' );
	}

	/**
	 * Videos are loaded when somebody plays them.
	 *
	 * @return array For GuardNgin_Fixes.
	 */
	public static function later() {
		$pages = array();
		foreach ( GuardNgin_Runner::results() as $r ) {
			foreach ( $r['items'] as $i ) {
				$pages = 'content-videos' === $i['id'] && isset( $i['pages'] ) ? (array) $i['pages'] : $pages;
			}
		}
		return self::turn_on( 'videos', '1', $pages );
	}

	/**
	 * Larger letters with two fingers, and names for screen readers.
	 *
	 * @return array For GuardNgin_Fixes.
	 */
	public static function access() { // lane zoom.
		$r     = current( self::open( array( home_url( '/' ) ) ) );
		$rule  = isset( $r['headers']['content-security-policy'] ) ? implode( ',', (array) $r['headers']['content-security-policy'] ) : '';
		$pages = GuardNgin_Output_Look::pages();
		return self::turn_on( 'access', GuardNgin_Output_Access::may( $rule ) ? '1' : '2', $pages ? $pages : array_values( GuardNgin_Tools::sample_pages() ) );
	}

	/**
	 * Divi does not load the spam check of Google, because no form uses it.
	 *
	 * @return array For GuardNgin_Fixes.
	 */
	public static function robot() { // lane zoom.
		$free = GuardNgin_Output_Robot::free();
		if ( ! $free ) {
			return array( 'ok' => false, 'message' => ( false === $free ? 'A form of this website uses the spam check of Google, or it is not clear if one does.' : 'GuardNgin could not look at all forms.' ) . ' Nothing was changed.', 'later' => true );
		}
		return self::turn_on( 'robot', '1', array_merge( GuardNgin_Output_Look::pages(), $free['forms'] ) );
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
			return (int) preg_match_all( '~\sclass\s*=\s*["\'][^"\']*\bet_animated\b~', $html );
		}
		return 'https' === $what ? count( GuardNgin_Output::plain( $html )['own'] ) : GuardNgin_Output::waiting( $html );
	}

	/**
	 * Open pages as a visitor, never from a page cache.
	 *
	 * @param array $pages Addresses.
	 * @return array Address => answer.
	 */
	private static function open( $pages ) {
		$out = array();
		foreach ( $pages as $url ) {
			$out[ $url ] = GuardNgin_Tools::get( add_query_arg( 'guardngin-look', wp_generate_password( 8, false ), $url ) );
		}
		return $out;
	}

	/**
	 * Turn it on, and look at the pages before and after.
	 *
	 * @param string $what  Switch.
	 * @param string $value Its new value.
	 * @param array  $pages Pages on which it was seen, the first two are opened, and the home page.
	 * @return array For GuardNgin_Fixes.
	 */
	private static function turn_on( $what, $value, $pages = array() ) {
		$option = GuardNgin_Output::SWITCHES[ $what ];
		// Another request can have done it a moment ago, and this one still remembers the time before.
		$was    = GuardNgin_Lock::fresh( $option, '' );
		$before = self::open( array_slice( array_unique( array_merge( array( home_url( '/' ) ), $pages ) ), 0, 3 ) );
		$n      = 0;
		foreach ( $before as $r ) {
			if ( 200 !== $r['code'] ) {
				return array( 'ok' => false, 'message' => 'The website ' . GuardNgin_Tools::answer( $r ) . ' before the change. Nothing was changed.', 'later' => true );
			}
			$n += self::left( $what, $r['body'], $value );
		}
		if ( ! $n ) {
			if ( (string) $was === $value ) {
				GuardNgin_Output::fresh();
				return array( 'ok' => true, 'message' => 'This was done already. Only saved pages were still old, so they were deleted. They come back by themselves.', 'quiet' => true );
			}
			return array( 'ok' => false, 'message' => 'GuardNgin opened the pages, and there was nothing to repair any more. Nothing was changed.', 'later' => true );
		}
		if ( (string) $was === $value ) {
			return array( 'ok' => false, 'message' => 'GuardNgin does this since an earlier fix, but the page still shows it. So something else makes it.', 'later' => true );
		}
		$old = array( $option => $was );
		$new = array( $option => $value );
		if ( ! GuardNgin_Fixes::note( $old, $new ) ) {
			return array( 'ok' => false, 'message' => 'The database did not keep the note for Undo. Nothing was changed.', 'later' => true );
		}
		update_option( $option, $value, true );
		return self::proven( $what, $old, $new, $before );
	}

	/**
	 * Is the website as good as before, and is the thing repaired? No = the old value comes back.
	 *
	 * @param string $what   Switch.
	 * @param array  $old    Option => value before.
	 * @param array  $new    Option => value now.
	 * @param array  $before Address => answer from before the change.
	 * @return array For GuardNgin_Fixes.
	 */
	private static function proven( $what, $old, $new, $before ) {
		$why = '';
		$had = 0;
		$has = 0;
		foreach ( self::open( array_keys( $before ) ) as $url => $r ) {
			$b    = $before[ $url ];
			$why  = $why || 200 === $r['code'] ? $why : 'The website ' . GuardNgin_Tools::answer( $r ) . ' after the change.';
			$same = ! $b || ( strlen( $r['body'] ) > 0.9 * strlen( $b['body'] ) && ( false === stripos( $b['body'], '</html>' ) || false !== stripos( $r['body'], '</html>' ) ) );
			$why  = $why || $same ? $why : 'A page was not complete after the change.';
			$had += $b ? self::left( $what, $b['body'] ) : 0;
			$has += self::left( $what, $r['body'], (string) current( $new ) );
			$why  = $why || ! $b || 'access' !== $what || self::same( $b['body'], $r['body'], $url ) ? $why : 'A form or the rest of a page was not the same after the change.'; // lane zoom
		}
		// The rest of the home page keeps its animations.
		if ( ! $why && ( 'still' === $what ? $had && $has >= $had : $has ) ) {
			$why = 'The pages did not change as they should.';
		}
		if ( $why ) {
			update_option( key( $old ), current( $old ) );
			return array( 'ok' => false, 'message' => $why . ' The old value is back.', 'later' => true );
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
		$r     = GuardNgin_Once::is_coming() ? array( 'code' => 0 ) : GuardNgin_Tools::get( home_url( '/' ) );
		$cache = 200 === $r['code'] && 'still' !== $what && self::left( $what, $r['body'], (string) current( $new ) ) ? ' Some saved pages are still old. They change when the page cache is cleared the next time.' : '';
		return array( 'ok' => true, 'message' => $say[ $what ] . $cache, 'old' => $old, 'new' => $new );
	}

	/**
	 * Is it the same page, apart from what GuardNgin writes into it? Words and pictures may differ: many pages show others every time.
	 *
	 * @param string $old Page before.
	 * @param string $new Page now.
	 * @param string $url Its address.
	 * @return bool
	 */
	private static function same( $old, $new, $url ) { // lane zoom.
		$same = static function ( $new ) use ( $old ) {
			$fields = '~<(?:form|input|textarea|select)\b~i';
			$tags   = substr_count( $old, '<' );
			return preg_match_all( $fields, $old ) === preg_match_all( $fields, $new ) && abs( substr_count( $new, '<' ) - $tags ) <= 10 + $tags / 10;
		};
		// A page that differs by itself gets a second chance.
		return $same( $new ) || $same( current( self::open( array( $url ) ) )['body'] );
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
