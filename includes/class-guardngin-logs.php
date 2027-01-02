<?php
/**
 * Nobody can open a log of PHP errors from outside. Lines of their own in the .htaccess of the public folder refuse every file with the
 * name error_log or debug.log, in all folders below. GuardNgin writes them only when a real log opens, and keeps them only when that log
 * is closed after it and the pages are as before.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';

/**
 * Class GuardNgin_Logs
 */
class GuardNgin_Logs {

	/** The fix. */
	const FIX = 'close-logs';

	const MARK = 'GuardNgin logs';

	/** Option: since when there is no log any more, while the rule is there. */
	const NONE = 'guardngin_logs_none';

	/** So many days without a log until the rule goes. */
	const DAYS = 30;

	/** So many logs are asked for. The rule is the same for all of them. */
	const MOST = 3;

	/** The lines. Only these two names: nothing else of the website can be hit. */
	const LINES = array(
		'<FilesMatch "^(error_log|debug\.log)$">',
		'<IfModule mod_authz_core.c>',
		'Require all denied',
		'</IfModule>',
		'<IfModule !mod_authz_core.c>',
		'Order allow,deny',
		'Deny from all',
		'</IfModule>',
		'</FilesMatch>',
	);

	/**
	 * What GuardNgin wrote, with its markers.
	 *
	 * @return string Pattern. Group 1: the end of the last line.
	 */
	private static function part() {
		$lines = array_merge( array( '# BEGIN ' . self::MARK ), self::LINES );
		$out   = '';
		foreach ( $lines as $line ) {
			$out .= '[ \t]*' . preg_quote( $line, '~' ) . '[ \t]*\r?\n';
		}
		return '~^' . $out . '[ \t]*# END ' . self::MARK . '[ \t]*(\r?\n|\z)~m';
	}

	/**
	 * Are the lines there, as GuardNgin writes them?
	 *
	 * @param string|null|false $text Content of the file.
	 * @return bool
	 */
	public static function has( $text ) {
		return 1 === preg_match( self::part(), (string) $text );
	}

	/**
	 * The content with the lines or without them. Every other byte stays. They stand first, because a file often ends without a line end.
	 *
	 * @param string $text Content.
	 * @param bool   $on   With the lines?
	 * @return string
	 */
	public static function with( $text, $on ) {
		$text = (string) preg_replace( self::part(), '', $text );
		$eol  = false !== strpos( $text, "\r\n" ) ? "\r\n" : "\n";
		return $on ? implode( $eol, array_merge( array( '# BEGIN ' . self::MARK ), self::LINES, array( '# END ' . self::MARK, '' ) ) ) . $text : $text;
	}

	/**
	 * Why can GuardNgin not close them, or why did it not work the last time?
	 *
	 * @return string Reason, empty when it can.
	 */
	public static function why_not() {
		$why = self::stops();
		$off = $why ? null : GuardNgin_Fix_Log::off( self::FIX );
		return $off && 'failed' === $off['why'] ? $off['message'] : $why;
	}

	/**
	 * What is in the way?
	 *
	 * @return string Reason, empty when nothing is.
	 */
	private static function stops() {
		if ( is_multisite() && ! is_main_site() ) {
			return 'The main website of the network takes care of it.';
		}
		$file = GuardNgin_Headers::file();
		$why  = GuardNgin_Htaccess::blocked( $file );
		$text = $why ? '' : GuardNgin_Htaccess::read( $file );
		if ( $why ) {
			return $why;
		}
		if ( null === $text ) {
			return 'There is no file .htaccess in the public folder.';
		}
		if ( self::has( $text ) ) {
			return 'GuardNgin has a rule against it, but the server does not follow it.';
		}
		if ( false !== strpos( $text, self::MARK ) ) {
			return 'Somebody else changed the lines "' . self::MARK . '" in the file .htaccess.';
		}
		return '';
	}

	/**
	 * Does a log open? As a step of a change.
	 *
	 * @param string $name Path in the folder of WordPress.
	 * @return bool|null Null = no clear answer.
	 */
	private static function opens( $name ) {
		$text = is_readable( ABSPATH . $name ) ? (string) file_get_contents( ABSPATH . $name, false, null, 0, 100 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		$r    = GuardNgin_Htaccess::page(
			set_url_scheme( site_url( '/' . $name ), (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) ),
			static function ( $r ) use ( $text ) {
				return 0 === strpos( $r['body'], $text );
			}
		);
		return '' === $text || ! $r['code'] || $r['code'] >= 500 || 429 === $r['code'] ? null : 200 === $r['code'] && $r['say'];
	}

	/**
	 * Close them.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function close() {
		return GuardNgin_Htaccess::work(
			self::FIX,
			static function () {
				$plan = GuardNgin_Steps::part( 'before', array( __CLASS__, 'plan' ) );
				if ( isset( $plan['ok'] ) ) {
					return $plan;
				}
				$text = base64_decode( $plan['text'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				return self::say(
					GuardNgin_Htaccess::change(
						GuardNgin_Headers::file(),
						$text,
						self::with( $text, true ),
						static function () use ( $plan ) {
							// First the pages: when one of them does not open, every second counts.
							$is = GuardNgin_Htaccess::look( $plan['was'] );
							foreach ( true === $is ? $plan['open'] : array() as $name ) {
								$open = self::opens( $name );
								if ( false !== $open ) {
									return $open ? 'wait' : null;
								}
							}
							return $is;
						}
					)
				);
			}
		);
	}

	/**
	 * Everything before the change.
	 *
	 * @return array text, was, open = names, or ok and message: then nothing is changed.
	 */
	public static function plan() {
		$no = self::stops();
		if ( $no ) {
			return array( 'ok' => false, 'message' => $no . ' Nothing was changed.', 'later' => true );
		}
		$text = (string) GuardNgin_Htaccess::read( GuardNgin_Headers::file() );
		$open = array();
		$dark = false;
		foreach ( array_slice( array_values( array_filter( GuardNgin_Leftovers::find(), array( 'GuardNgin_Leftovers', 'is_log' ) ) ), 0, 20 ) as $name ) {
			$is   = self::opens( $name );
			$dark = $dark || null === $is;
			if ( $is ) {
				$open[] = $name;
			}
			if ( count( $open ) >= self::MOST ) {
				break;
			}
		}
		if ( ! $open ) {
			return $dark ? self::say( 'unsure' ) : array( 'ok' => true, 'message' => 'Visitors cannot open a log here. Nothing was changed.' );
		}
		$was  = GuardNgin_Htaccess::look();
		$slow = GuardNgin_Steps::too_slow();
		if ( $slow ) {
			return array( 'ok' => false, 'message' => 'Nothing was changed. ' . $slow, 'later' => 1 );
		}
		if ( ! is_array( $was ) ) {
			return self::say( 'unsure' );
		}
		$try = GuardNgin_Htaccess::try_lines( self::LINES );
		return true === $try ? array( 'text' => base64_encode( $text ), 'was' => $was, 'open' => $open ) : self::say( false === $try ? 'refused' : 'late' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * The result in words.
	 *
	 * @param string $why See GuardNgin_Htaccess::change(). refused = already in the folder for the trial.
	 * @return array ok, message, old, new.
	 */
	private static function say( $why ) {
		$all = array(
			'refused' => array( 'This server does not allow the rule. GuardNgin tried it in a folder of its own, and changed nothing else.', 90 ),
			'deaf'    => array( 'The server does not follow the rule, so it was taken out again.', 90 ),
			'error'   => array( 'With the rule a page did not open any more, so it was taken out again at once.', 90 ),
			'left'    => array( 'The website was not as good as before, and the file .htaccess could not be put back. GuardNgin tries again.', 6 ),
			'write'   => array( 'WordPress may not change the file .htaccess.', 6 ),
			'busy'    => array( 'Another program changed the file .htaccess at the same time. GuardNgin tries again later.', 6 ),
			'unsure'  => array( 'The website gave no clear answer to its own server, so nothing was changed. GuardNgin tries again later.', 6 ),
			'late'    => array( 'The server did not show in time that it reads a new file .htaccess, so nothing was changed. GuardNgin tries again tomorrow.', 1 ),
			'seldom'  => array( GuardNgin_Htaccess::SELDOM, 6 ),
		);
		return $why
			? array( 'ok' => false, 'message' => $all[ $why ][0], 'later' => $all[ $why ][1] ) + ( in_array( $why, array( 'unsure', 'late' ), true ) ? array( 'unsure' => true ) : array() )
			: array( 'ok' => true, 'message' => 'Visitors cannot open the logs of PHP errors any more. Tested on the website.', 'old' => array(), 'new' => array() );
	}

	/**
	 * Take the lines out, without a question to the website: no page needs them.
	 *
	 * @return bool Are they out?
	 */
	public static function leave() {
		if ( is_multisite() && ! is_main_site() ) {
			return true;
		}
		GuardNgin_Htaccess::back();
		$file = GuardNgin_Headers::file();
		$text = GuardNgin_Htaccess::read( $file );
		return ! self::has( $text ) || ( false === GuardNgin_Sight::ask( 'is_link', $file ) && GuardNgin_Htaccess::put( $file, self::with( $text, false ), $text ) );
	}

	/**
	 * The check came to its end: is there a log on this website?
	 *
	 * @param bool $any Is there one?
	 */
	public static function saw( $any ) {
		if ( GuardNgin_Site::readonly() || ( is_multisite() && ! is_main_site() ) ) {
			return;
		}
		$since = get_option( self::NONE );
		if ( $any ) {
			$since && delete_option( self::NONE );
		} elseif ( ! $since && self::has( GuardNgin_Htaccess::read( GuardNgin_Headers::file() ) ) ) {
			update_option( self::NONE, time(), false );
		}
	}

	/**
	 * Is PHP or WordPress told to write such a log? Then the next error makes it again, and without the rule it would be open until
	 * the night.
	 *
	 * @return bool True also when PHP does not say it.
	 */
	private static function is_told() {
		$ini = GuardNgin_Sight::ask( 'ini_get', 'error_log' );
		return ! is_string( $ini ) || in_array( basename( $ini ), array( 'error_log', 'debug.log' ), true ) || ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG );
	}

	/** At the end of a round: no log for 30 days, and nobody is told to write one, so the rule goes too. */
	public static function rest() {
		$since = (int) get_option( self::NONE );
		if ( ! $since || $since > time() - self::DAYS * DAY_IN_SECONDS || GuardNgin_Site::readonly() || self::is_told() || false !== get_option( GuardNgin_Htaccess::OPEN ) || GuardNgin_Steps::going() ) {
			return;
		}
		$had = self::has( GuardNgin_Htaccess::read( GuardNgin_Headers::file() ) );
		if ( $had && ! self::leave() ) {
			return; // The next round tries it again.
		}
		delete_option( self::NONE );
		$had && GuardNgin_Events::add( 'fix', 'left-logs-over', 'info', 'The rule that closes logs of PHP errors was taken out', array( 'ok' => true, 'by' => 'automatic', 'message' => 'There was no such log for ' . self::DAYS . ' days. When one comes back, GuardNgin closes it again.' ) );
	}

	/**
	 * Undo of a person.
	 *
	 * @return array ok, message.
	 */
	public static function open() {
		if ( ! self::has( GuardNgin_Htaccess::read( GuardNgin_Headers::file() ) ) ) {
			return array( 'ok' => false, 'message' => 'The lines of GuardNgin are not there any more, or somebody changed them. Nothing was changed.' );
		}
		return self::leave()
			? array( 'ok' => true, 'message' => 'The rule is out of the file .htaccess.' )
			: array( 'ok' => false, 'message' => 'WordPress may not change the file .htaccess. Nothing was changed.' );
	}
}
