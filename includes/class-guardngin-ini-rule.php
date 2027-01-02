<?php
/**
 * Nobody can open the settings files of PHP, .user.ini and php.ini, from outside. GuardNgin writes the lines for it in the .htaccess of the
 * public folder before it raises PHP values, and only on a server that gives these files out.
 *
 * Servers differ in what they follow, so the ways are tried one after the other: first in a folder of their own, then in the public
 * folder with a real file. A way stays only when that file is closed after it and the pages are as before.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Ini_Rule
 */
class GuardNgin_Ini_Rule {

	const MARK = 'GuardNgin settings files';

	/** The files. Only these two names: nothing else of the website can be hit. */
	const NAMES = array( '.user.ini', 'php.ini' );

	/** The ways. Apache follows the first one, LiteSpeed often the second one. */
	const WAYS = array(
		'require' => array(
			'<FilesMatch "^(\.user\.ini|php\.ini)$">',
			'<IfModule mod_authz_core.c>',
			'Require all denied',
			'</IfModule>',
			'<IfModule !mod_authz_core.c>',
			'Order allow,deny',
			'Deny from all',
			'</IfModule>',
			'</FilesMatch>',
		),
		'deny'    => array(
			'<FilesMatch "^(\.user\.ini|php\.ini)$">',
			'Order allow,deny',
			'Deny from all',
			'</FilesMatch>',
		),
		'rewrite' => array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteRule (^|/)(\.user\.ini|php\.ini)$ - [F,L]',
			'</IfModule>',
		),
	);

	/** What stands in .user.ini during the test, when there is no such file. PHP does nothing with it. */
	const PROBE = "; GuardNgin tests whether visitors can open this file. It goes by itself.\n";

	// ---------------------------------------------------------------- The lines.

	/**
	 * What GuardNgin wrote, with its markers.
	 *
	 * @return string Pattern.
	 */
	private static function part() {
		$ways = array();
		foreach ( self::WAYS as $lines ) {
			$way = '';
			foreach ( $lines as $line ) {
				$way .= '[ \t]*' . preg_quote( $line, '~' ) . '[ \t]*\r?\n';
			}
			$ways[] = $way;
		}
		return '~^[ \t]*# BEGIN ' . self::MARK . '[ \t]*\r?\n(?:' . implode( '|', $ways ) . ')[ \t]*# END ' . self::MARK . '[ \t]*(?:\r?\n|\z)~m';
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
	 * The content with the lines or without them. Every other byte stays.
	 *
	 * @param string $text Content.
	 * @param string $way  Key of WAYS. Empty = without.
	 * @return string
	 */
	public static function with( $text, $way = '' ) {
		$text = (string) preg_replace( self::part(), '', $text );
		$eol  = false !== strpos( $text, "\r\n" ) ? "\r\n" : "\n";
		return $way ? implode( $eol, array_merge( array( '# BEGIN ' . self::MARK ), self::WAYS[ $way ], array( '# END ' . self::MARK, '' ) ) ) . $text : $text;
	}

	// ---------------------------------------------------------------- Before the values are raised.

	/**
	 * Make sure that no visitor can open this file, before GuardNgin writes something in it. Only with the lock, and as a part of the fix.
	 *
	 * @param string $fix  Fix that needs it.
	 * @param string $file Path of the settings file.
	 * @return array ok, message, later, and half as in GuardNgin_Htaccess::work(). With ok the settings file is as before.
	 */
	public static function ready( $fix, $file ) {
		if ( ! in_array( basename( $file ), self::NAMES, true ) ) {
			return array( 'ok' => true ); // Another name on this server. The fix asks for the file after it was written.
		}
		return GuardNgin_Htaccess::work(
			$fix,
			static function () use ( $file ) {
				$there = GuardNgin_Steps::step(
					'probe',
					static function () use ( $file ) {
						return self::probe( $file );
					}
				);
				// Read again in each request: what somebody else wrote there does not belong into the database.
				$text = $there ? substr( trim( (string) GuardNgin_Htaccess::read( $file ) ), 0, 100 ) : '';
				if ( '' === $text ) {
					return self::no( 'WordPress could not change the file ' . basename( $file ) . '.', true );
				}
				try {
					$r = self::shut( $file, $text );
				} catch ( GuardNgin_Later $e ) {
					throw $e; // It goes on in the next request, with the same file.
				} catch ( Throwable $e ) {
					self::clean( $file );
					throw $e;
				}
				if ( $r['ok'] ) {
					// What comes after this asks the pages too. Without the time for it, it is done in the next request.
					GuardNgin_Steps::step(
						'room',
						static function () {
							return true;
						},
						GuardNgin_Memory::ROOM
					);
				}
				self::clean( $file );
				return $r;
			}
		);
	}

	/**
	 * A file to ask for. What somebody has written there is taken as it is. Without it a comment stands there during the test.
	 *
	 * @param string $file Path.
	 * @return bool Is there a file with text?
	 */
	private static function probe( $file ) {
		$text = GuardNgin_Htaccess::read( $file );
		if ( null === $text || ( is_string( $text ) && '' === trim( $text ) ) ) {
			return GuardNgin_Htaccess::put( $file, $text . self::PROBE, $text );
		}
		return is_string( $text );
	}

	/**
	 * Take the comment of the test away. A file without anything else goes.
	 *
	 * @param string $file Path.
	 */
	public static function clean( $file ) {
		$text = GuardNgin_Htaccess::read( $file );
		if ( is_string( $text ) && self::PROBE === substr( $text, -strlen( self::PROBE ) ) ) {
			$rest = substr( $text, 0, -strlen( self::PROBE ) );
			GuardNgin_Htaccess::put( $file, '' === $rest ? null : $rest, $text );
		}
	}

	/**
	 * Can a visitor open the file?
	 *
	 * @param string $file Path.
	 * @param string $text Start of its text.
	 * @param bool   $shut After something was done to close it: then only an answer that refuses the file says that it is closed. A page of
	 *                     a cache, a redirect or a login says nothing about the file.
	 * @return bool|null Null = no clear answer.
	 */
	private static function opens( $file, $text, $shut = false ) {
		$r = GuardNgin_Htaccess::page(
			home_url( '/' . basename( $file ) ),
			static function ( $r ) use ( $text ) {
				return false !== strpos( $r['body'], $text );
			},
			2
		);
		if ( $shut && ! $r['say'] ) {
			return in_array( $r['code'], array( 401, 403, 404 ), true ) ? false : null;
		}
		return ! $r['code'] || $r['code'] >= 500 || 429 === $r['code'] ? null : (bool) $r['say'];
	}

	/**
	 * Close it, when it opens.
	 *
	 * @param string $file Path of the settings file.
	 * @param string $text Start of its text.
	 * @return array See ready().
	 */
	private static function shut( $file, $text ) {
		$unsure = 'The website gave no clear answer to its own server.';
		$is     = self::opens( $file, $text );
		if ( ! $is ) {
			return null === $is ? self::no( $unsure, 'night' ) : array( 'ok' => true, 'message' => 'Visitors cannot open the file.' );
		}
		$top = GuardNgin_Headers::file();
		$was = GuardNgin_Steps::step(
			'before',
			static function () use ( $top ) {
				$text = GuardNgin_Htaccess::blocked( $top ) ? null : GuardNgin_Htaccess::read( $top );
				// Lines that somebody changed between the markers are not ours, so GuardNgin does not write a second pair.
				return is_string( $text ) && false === strpos( self::with( $text ), self::MARK ) ? base64_encode( $text ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			}
		);
		if ( false === $was ) {
			return self::rights( $file, $text );
		}
		$was  = base64_decode( $was ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$look = GuardNgin_Htaccess::look();
		$slow = GuardNgin_Steps::too_slow();
		if ( $slow || ! is_array( $look ) ) {
			return self::no( $slow ? $slow : $unsure, $slow ? true : 'night' );
		}
		foreach ( array_keys( self::WAYS ) as $way ) {
			// One result for the whole way: a later request must know why an earlier way went back.
			$why = GuardNgin_Steps::part(
				'way ' . $way,
				static function () use ( $way, $top, $was, $look, $file, $text ) {
					// In the folder of the trial only one thing is asked: does the server accept these lines? The file itself is asked below.
					// A way that is there already does not work on this server any more.
					if ( self::with( $was, $way ) === $was || ! GuardNgin_Htaccess::try_lines( self::WAYS[ $way ] ) ) {
						return 'deaf';
					}
					return GuardNgin_Htaccess::change(
						$top,
						$was,
						self::with( $was, $way ),
						static function () use ( $look, $file, $text ) {
							// First the pages: when one of them does not open, every second counts.
							$is = GuardNgin_Htaccess::look( $look );
							if ( true !== $is ) {
								return $is;
							}
							$open = self::opens( $file, $text, true );
							return null === $open ? null : ( $open ? 'wait' : true );
						}
					);
				}
			);
			if ( '' === $why ) {
				return array( 'ok' => true, 'message' => 'A rule in the file .htaccess closes the file.' );
			}
			if ( 'deaf' !== $why ) {
				// Also after an error on a page: no second try at once on a website that visitors see.
				return 'seldom' === $why ? self::no( GuardNgin_Htaccess::SELDOM, true ) : self::no( 'The rule that closes the file ' . basename( $file ) . ' for visitors could not be proven.', 'night' );
			}
		}
		return self::rights( $file, $text );
	}

	/**
	 * No rule works here. Is the file closed when only its owner may read it? Then the fix can go on: it takes these rights after it wrote.
	 *
	 * @param string $file Path.
	 * @param string $text Start of its text.
	 * @return array See ready().
	 */
	private static function rights( $file, $text ) {
		$is = GuardNgin_Steps::part(
			'rights',
			static function () use ( $file, $text ) {
				$mode = (int) GuardNgin_Sight::ask( 'fileperms', $file ) & 0777;
				if ( ! $mode || ! GuardNgin_Sight::can( 'chmod' ) || ! @chmod( $file, 0600 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- asked after it.
					return true;
				}
				try {
					return self::opens( $file, $text, true );
				} finally {
					@chmod( $file, $mode ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- also when the answer comes in the next request.
				}
			}
		);
		return false === $is ? array( 'ok' => true, 'message' => 'Visitors cannot open the file with other rights.' ) : self::no( 'On this server a visitor could open the file ' . basename( $file ) . ', and no rule closes it.', null === $is ? 'night' : GuardNgin_Values::DAYS );
	}

	/**
	 * It is not proven, so nothing is written.
	 *
	 * @param string          $why   One sentence.
	 * @param bool|int|string $later See GuardNgin_Fixes::until().
	 * @return array
	 */
	private static function no( $why, $later ) {
		return array( 'ok' => false, 'message' => $why, 'later' => $later );
	}

	// ---------------------------------------------------------------- The way back.

	/**
	 * Is a settings file with content there? Then the rule stays: without it visitors could read the file again.
	 *
	 * @return bool True also when PHP may not read one.
	 */
	private static function is_needed() {
		foreach ( array_unique( array( dirname( GuardNgin_Headers::file() ) . '/', ABSPATH, ABSPATH . 'wp-admin/', WP_CONTENT_DIR . '/' ) ) as $dir ) {
			foreach ( self::NAMES as $name ) {
				$text = GuardNgin_Htaccess::read( $dir . $name );
				if ( false === $text || ! in_array( trim( (string) $text ), array( '', trim( self::PROBE ) ), true ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The lines go when no settings file with content is there any more. After Undo, and at the end of each round.
	 *
	 * @return bool Is the rule still there?
	 */
	public static function rest() {
		if ( GuardNgin_Site::readonly() || ( is_multisite() && ! is_main_site() ) ) {
			return false;
		}
		$has  = self::has( GuardNgin_Htaccess::read( GuardNgin_Headers::file() ) );
		$busy = false !== get_option( GuardNgin_Htaccess::OPEN ) || GuardNgin_Steps::going();
		$busy || self::clean( dirname( GuardNgin_Headers::file() ) . '/' . self::NAMES[0] );
		return $has && ( $busy || self::is_needed() || ! self::leave() );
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
		self::clean( dirname( $file ) . '/' . self::NAMES[0] );
		$text = GuardNgin_Htaccess::read( $file );
		return ! self::has( $text ) || ( false === GuardNgin_Sight::ask( 'is_link', $file ) && GuardNgin_Htaccess::put( $file, self::with( $text ), $text ) );
	}
}
