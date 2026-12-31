<?php
/**
 * Two things in the .htaccess of the public folder, between markers of their own and only as Header lines: the version of
 * PHP is not shown, and browsers remember that this website has https (HSTS).
 *
 * HSTS cannot be taken back quickly, because browsers remember it. So it starts with one day, and gets longer in steps.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Headers
 */
class GuardNgin_Headers {

	/** Option: since = start of the step now, bad = last problem with the certificate, zero = start of the way out. */
	const STATE = 'guardngin_headers';

	const MARK = 'GuardNgin headers';

	/** How long browsers remember it => days until the next step. */
	const STEPS = array( 86400 => 7, 2592000 => 30, 31536000 => 0 );

	/** Days that browsers are told to forget it, before the line goes. */
	const OUT = 30;

	/** Days that the certificate must be valid. */
	const DAYS = 14;

	/** Days left on the certificate, for the tests: a function instead of a question to the server. @var callable|null */
	public static $days = null;

	// ---------------------------------------------------------------- The part between the markers.

	/**
	 * The .htaccess of the public folder.
	 *
	 * @return string
	 */
	public static function file() {
		$abs  = trailingslashit( wp_normalize_path( ABSPATH ) );
		$home = trim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		$site = trim( (string) wp_parse_url( (string) get_option( 'siteurl' ), PHP_URL_PATH ), '/' );
		$sub  = '' === $home ? $site : ( 0 === strpos( $site, $home . '/' ) ? substr( $site, strlen( $home ) + 1 ) : '' );
		return ( '' !== $sub && '/' . $sub . '/' === substr( $abs, -strlen( $sub ) - 2 ) ? substr( $abs, 0, -strlen( $sub ) - 1 ) : $abs ) . '.htaccess';
	}

	/**
	 * The lines.
	 *
	 * @param array $want php (hide its version), hsts (seconds, null = no line).
	 * @return array Empty when nothing is wanted.
	 */
	public static function lines( $want ) {
		$lines = array_merge(
			$want['php'] ? array( 'Header unset X-Powered-By', 'Header always unset X-Powered-By' ) : array(),
			null === $want['hsts'] ? array() : array( 'Header always set Strict-Transport-Security "max-age=' . $want['hsts'] . '"' )
		);
		return $lines ? array_merge( array( '<IfModule mod_headers.c>' ), $lines, array( '</IfModule>' ) ) : array();
	}

	/**
	 * What is in the file now?
	 *
	 * @param string|null|false $text Content.
	 * @return array See lines().
	 */
	public static function here( $text ) {
		$part = self::part( (string) $text );
		return array(
			'php'  => false !== strpos( $part, 'Header unset X-Powered-By' ),
			'hsts' => preg_match( '~Strict-Transport-Security "max-age=(\d+)"~', $part, $m ) ? (int) $m[1] : null,
		);
	}

	/**
	 * What stands between the markers.
	 *
	 * @param string $text Content.
	 * @return string
	 */
	private static function part( $text ) {
		return preg_match( '~^[ \t]*# BEGIN ' . self::MARK . '[ \t]*\r?\n(.*?)^[ \t]*# END ' . self::MARK . '[ \t]*\r?$~ms', $text, $m ) ? $m[1] : '';
	}

	/**
	 * The content with exactly these lines between the markers. Every other byte stays, also CRLF and a last line without
	 * an end. Without lines the markers go too, and the content is what it was before they came.
	 *
	 * @param string $text Content.
	 * @param array  $want See lines().
	 * @return string
	 */
	public static function with( $text, $want ) {
		$lines = self::lines( $want );
		$old   = preg_match( '~^[ \t]*# BEGIN ' . self::MARK . '[ \t]*\r?\n.*?^[ \t]*# END ' . self::MARK . '[ \t]*(\r?\n|\z)~ms', $text, $m, PREG_OFFSET_CAPTURE );
		$eol   = false !== strpos( $old ? $m[0][0] : $text, "\r\n" ) ? "\r\n" : "\n";
		$part  = implode( $eol, array_merge( array( '# BEGIN ' . self::MARK ), $lines, array( '# END ' . self::MARK ) ) );
		if ( ! $old ) {
			return $lines ? $text . ( '' === $text || "\n" === substr( $text, -1 ) ? $part . $eol : $eol . $part ) : $text;
		}
		$head = substr( $text, 0, $m[0][1] );
		$tail = substr( $text, $m[0][1] + strlen( $m[0][0] ) );
		if ( $lines ) {
			return $head . $part . $m[1][0] . $tail;
		}
		// The part is the end of the file and has no line end: then the line end before it came with it.
		return ( '' === $m[1][0] ? preg_replace( '~\r?\n\z~', '', $head ) : $head ) . $tail;
	}

	/**
	 * Why can GuardNgin not write there?
	 *
	 * @return string Reason, empty when it can.
	 */
	public static function blocked() {
		$text = GuardNgin_Htaccess::read( self::file() );
		$why  = GuardNgin_Htaccess::blocked( self::file() );
		if ( $why ) {
			return $why;
		}
		if ( null === $text ) {
			return 'There is no file .htaccess in the public folder.';
		}
		if ( GuardNgin_Htaccess::stuck() ) {
			return 'An earlier change of the file .htaccess is not finished yet.';
		}
		if ( preg_match_all( '~# (BEGIN|END) ' . self::MARK . '~', $text, $m ) && ( array( 'BEGIN', 'END' ) !== $m[1] || '' === self::part( $text ) ) ) {
			return 'The markers "BEGIN GuardNgin headers" and "END GuardNgin headers" in the file .htaccess are not one pair.';
		}
		if ( array_diff( array_filter( array_map( 'trim', explode( "\n", self::part( $text ) ) ) ), self::lines( self::here( $text ) ) ) ) {
			return 'Somebody else changed the lines between "BEGIN GuardNgin headers" and "END GuardNgin headers" in the file .htaccess.';
		}
		// The next line would become a part of this one.
		return '\\' === substr( rtrim( $text ), -1 ) ? 'The last line of the file .htaccess is not complete.' : '';
	}

	// ---------------------------------------------------------------- What the website sends.

	/**
	 * Does an answer show the version of PHP? "WP Rocket/3" in the same header is not one.
	 *
	 * @param array $r Answer.
	 * @return bool
	 */
	public static function shows_php( $r ) {
		return 1 === preg_match( '~\bPHP/\d~i', implode( ',', GuardNgin_Htaccess::header( $r, 'x-powered-by' ) ) );
	}

	/**
	 * The HSTS of an answer.
	 *
	 * @param array $r Answer.
	 * @return array Texts.
	 */
	private static function sent( $r ) {
		return GuardNgin_Htaccess::header( $r, 'strict-transport-security' );
	}

	/**
	 * HSTS that somebody else wrote in the file. The answer does not always show it: a condition can keep it for https.
	 *
	 * @return array Texts.
	 */
	private static function foreign() {
		$text = self::with( (string) GuardNgin_Htaccess::read( self::file() ), array( 'php' => false, 'hsts' => null ) );
		return preg_match( '~^[ \t]*Header[ \t][^\n]*\bStrict-Transport-Security"?[ \t]+"?([^"\r\n]*)~mi', $text, $m ) ? array( trim( $m[1] ) ) : array();
	}

	/**
	 * What GuardNgin knows.
	 *
	 * @param string $key since, bad or zero.
	 * @return int Time, 0 = nothing.
	 */
	private static function state( $key ) {
		$all = get_option( self::STATE );
		return is_array( $all ) && isset( $all[ $key ] ) ? (int) $all[ $key ] : 0;
	}

	/**
	 * Remember.
	 *
	 * @param array $new Key => time, 0 = forget.
	 */
	private static function remember( $new ) {
		if ( ! GuardNgin_Runner::readonly() ) {
			$all = get_option( self::STATE );
			update_option( self::STATE, array_filter( array_merge( is_array( $all ) ? $all : array(), $new ) ), false );
		}
	}

	/**
	 * When may browsers remember it longer? A problem with the certificate starts the time again.
	 *
	 * @param int $age Seconds of now.
	 * @return int Time, 0 = never: it is the last step.
	 */
	private static function due( $age ) {
		return empty( self::STEPS[ $age ] ) ? 0 : max( self::state( 'since' ), self::state( 'bad' ) ) + self::STEPS[ $age ] * DAY_IN_SECONDS;
	}

	/**
	 * Why must HSTS not start or get longer now?
	 *
	 * @param array $home Answer of the home page, asked with a check of the certificate.
	 * @return string Reason, empty when everything is right.
	 */
	private static function not_ready( $home ) {
		$url = wp_parse_url( home_url( '/' ) );
		if ( 'https' !== $url['scheme'] ) {
			return 'The address of this website is not https.';
		}
		if ( GuardNgin_Https::since() > time() - WEEK_IN_SECONDS ) {
			return 'The website has https on every page for less than 7 days.';
		}
		if ( is_multisite() ) {
			return 'This is a network, and the line would count for the addresses of all its websites.';
		}
		if ( self::neighbours() ) {
			return 'Another website is in a folder of this one, and the line would count for that one too.';
		}
		$days = call_user_func( self::$days ? self::$days : array( GuardNgin_Runner::load( 'security' ), 'ssl_days' ), $url['host'] );
		if ( ( null !== $days && $days < self::DAYS ) || ( ! $home['code'] && preg_match( '~cURL error (51|60)\b|certificate~i', $home['error'] ) ) ) {
			self::remember( array( 'bad' => time() ) );
			return 'The SSL certificate is not in order, or ends in less than ' . self::DAYS . ' days.';
		}
		if ( null === $days ) {
			return 'The SSL certificate could not be read.';
		}
		if ( 200 !== $home['code'] ) {
			return 'The home page ' . GuardNgin_Tools::answer( $home ) . '.';
		}
		if ( self::state( 'bad' ) > time() - WEEK_IN_SECONDS ) {
			return 'There was a problem with the SSL certificate in the last 7 days.';
		}
		$to = GuardNgin_Htaccess::header( GuardNgin_Tools::get( set_url_scheme( home_url( '/' ), 'http' ), array( 'redirection' => 0, 'timeout' => 6 ) ), 'location' );
		return $to && 0 === stripos( $to[0], 'https://' ) ? '' : 'http does not go to https.';
	}

	/**
	 * Is there another website in a folder of this one? The server uses the .htaccess of the public folder for it too.
	 *
	 * @return bool
	 */
	private static function neighbours() {
		$root = dirname( self::file() ) . '/';
		foreach ( (array) @scandir( $root ) as $name ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$name = (string) $name;
			if ( '' !== $name && '.' !== $name[0] && is_dir( $root . $name ) && trailingslashit( wp_normalize_path( ABSPATH ) ) !== $root . $name . '/' && ( is_file( $root . $name . '/wp-load.php' ) || preg_match( '~^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$~i', $name ) ) ) {
				return true;
			}
		}
		return false;
	}

	// ---------------------------------------------------------------- The two points.

	/**
	 * Both points. One question to the home page, and one to the certificate while HSTS is not at its last step.
	 *
	 * @return array Items.
	 */
	public static function points() {
		if ( is_multisite() && ! is_main_site() ) {
			return array(); // The main site takes care of it.
		}
		$home = GuardNgin_Htaccess::ask( home_url( '/' ), 1 );
		$here = self::here( GuardNgin_Htaccess::read( self::file() ) );
		$no   = self::blocked();
		return array( self::php_point( $home, $here, $no ), self::hsts_point( $home, $here, $no ) );
	}

	/**
	 * Is the version of PHP shown?
	 *
	 * @param array  $home Answer of the home page.
	 * @param array  $here See here().
	 * @param string $no   Why nothing can be written.
	 * @return array Item.
	 */
	private static function php_point( $home, $here, $no ) {
		$t = 'GuardNgin_Tools';
		if ( 200 !== $home['code'] ) {
			return $t::item( 'security-php-version', 'info', 'Does the website show its PHP version? It could not be looked at', 'The home page ' . $t::answer( $home ) . '. GuardNgin looks again next night.' );
		}
		if ( ! self::shows_php( $home ) ) {
			return $t::item( 'security-php-version', 'ok', 'The website does not show its PHP version', $here['php'] ? 'GuardNgin takes it out of every answer, with two lines in the file .htaccess.' : '' );
		}
		$off = GuardNgin_Fixes::off( 'hide-php' );
		$why = $here['php'] ? 'GuardNgin has lines against it in the file .htaccess, but the server does not follow them.' : ( $no ? $no : ( $off && 'failed' === $off['why'] ? $off['message'] : '' ) );
		if ( $why ) {
			return $t::item( 'security-php-version', 'ask', 'The website shows its PHP version', $why . ' Ask the hosting company to switch off "expose_php" in the settings of PHP.' );
		}
		return $t::item( 'security-php-version', 'fix', 'The website shows its PHP version', 'It helps somebody who looks for old versions. GuardNgin takes it out of every answer, and tests the website after that.', 'hide-php' );
	}

	/**
	 * HSTS.
	 *
	 * @param array  $home Answer of the home page.
	 * @param array  $here See here().
	 * @param string $no   Why nothing can be written.
	 * @return array Item.
	 */
	private static function hsts_point( $home, $here, $no ) {
		$t    = 'GuardNgin_Tools';
		$what = 'With HSTS a browser remembers that this website has https, and never opens it without. ';
		$sent = self::sent( $home );
		$age  = $here['hsts'];
		if ( null === $age ) {
			$sent = $sent ? $sent : self::foreign();
			if ( $sent ) {
				return $t::item( 'security-hsts', 'ok', 'HSTS is on', $what . 'Somebody else set it already (' . $sent[0] . '), so GuardNgin leaves it alone. Browsers that know it open this website only with https, for as long as it says.' );
			}
			$wait = self::not_ready( $home );
			if ( $wait ) {
				return $t::item( 'security-hsts', 'info', 'HSTS is not on yet', $what . 'GuardNgin does not switch it on now: ' . $wait );
			}
			$off = GuardNgin_Fixes::off( 'hsts' );
			$why = $no ? $no : ( $off && 'failed' === $off['why'] ? $off['message'] : '' );
			if ( $why ) {
				return $t::item( 'security-hsts', 'ask', 'HSTS could not be switched on', $what . $why . ' Ask the hosting company to send this with every page: Strict-Transport-Security: max-age=86400. After some weeks without a problem it can be 31536000.' );
			}
			return $t::item( 'security-hsts', 'fix', 'HSTS is not on', $what . 'GuardNgin switches it on for 1 day first, and makes it longer after some weeks without a problem.', 'hsts' );
		}
		if ( 0 === $age ) {
			if ( ! self::state( 'zero' ) ) {
				self::remember( array( 'zero' => time() ) );
			}
			$day = ( self::state( 'zero' ) ? self::state( 'zero' ) : time() ) + self::OUT * DAY_IN_SECONDS;
			return $day > time()
				? $t::item( 'security-hsts', 'info', 'HSTS is being switched off', 'Browsers remember HSTS, so the website tells them until ' . wp_date( 'Y-m-d', $day ) . ' to forget it. Keep https working until then. After that GuardNgin takes the line out.' )
				: $t::item( 'security-hsts', 'fix', 'HSTS is switched off', 'Browsers had ' . self::OUT . ' days to forget it. GuardNgin takes the line out of the file .htaccess.', 'hsts-end' );
		}
		if ( 200 === $home['code'] && ! $sent ) {
			return $t::item( 'security-hsts', 'ask', 'HSTS is not sent any more', 'The line of GuardNgin is in the file .htaccess, but the server does not follow it. Ask the hosting company whether the server still reads .htaccess, and sends the header Strict-Transport-Security.' );
		}
		if ( ! self::state( 'since' ) ) {
			self::remember( array( 'since' => time() ) );
		}
		$say = 'HSTS is on, for ' . self::words( $age );
		if ( count( $sent ) > 1 ) {
			return $t::item( 'security-hsts', 'ok', $say, $what . 'The server or a plugin sends it too, so GuardNgin does not make it longer.' );
		}
		if ( ! self::due( $age ) ) {
			return $t::item( 'security-hsts', 'ok', $say, $what );
		}
		$wait = self::not_ready( $home );
		$due  = self::due( $age ); // A problem of now has moved it.
		$off  = GuardNgin_Fixes::off( 'hsts' );
		$why  = $wait ? $wait : ( $no ? $no : ( $off && 'failed' === $off['why'] ? $off['message'] : '' ) );
		if ( $due > time() || $why ) {
			return $t::item( 'security-hsts', 'ok', $say, $what . 'GuardNgin makes it longer after ' . wp_date( 'Y-m-d', max( $due, time() ) ) . ', when there is no problem.' . ( $why ? ' Now there is one: ' . $why : '' ) );
		}
		return $t::item( 'security-hsts', 'fix', $say, $what . 'There was no problem since then, so GuardNgin makes it longer: ' . self::words( self::after( $age ) ) . '.', 'hsts' );
	}

	/**
	 * A time in words.
	 *
	 * @param int $age Seconds.
	 * @return string
	 */
	private static function words( $age ) {
		$all = array( 86400 => '1 day', 2592000 => '30 days', 31536000 => '1 year' );
		return isset( $all[ $age ] ) ? $all[ $age ] : $age . ' seconds';
	}

	/**
	 * The next step.
	 *
	 * @param int|null $age Seconds of now, null = not on.
	 * @return int Seconds.
	 */
	private static function after( $age ) {
		foreach ( array_keys( self::STEPS ) as $step ) {
			if ( $step > (int) $age ) {
				return $step;
			}
		}
		return (int) $age;
	}

	// ---------------------------------------------------------------- The changes.

	/**
	 * Write these lines, and keep them only when the website is as good as before and sends what it should.
	 *
	 * @param array $change What becomes different, see lines().
	 * @return array ok, message.
	 */
	private static function write( $change ) {
		return GuardNgin_Htaccess::timed(
			static function () use ( $change ) {
				$no   = self::blocked();
				$file = self::file();
				$text = GuardNgin_Htaccess::read( $file );
				if ( $no || ! is_string( $text ) ) {
					return array( 'ok' => false, 'message' => $no . ' Nothing was changed.', 'later' => true );
				}
				$had  = self::here( $text );
				$want = array_merge( $had, $change );
				$good = static function ( $r ) use ( $had, $want ) {
					$sent = self::sent( $r );
					if ( null === $want['hsts'] ? null !== $had['hsts'] && in_array( 'max-age=' . $had['hsts'], $sent, true ) : array( 'max-age=' . $want['hsts'] ) !== $sent ) {
						return false;
					}
					return ! $want['php'] || ! self::shows_php( $r );
				};
				$was = GuardNgin_Htaccess::look();
				if ( ! $was ) {
					return self::say( 'unsure' );
				}
				// The folder for the trial still has the lines of the public folder above it, so there it only counts what comes new.
				$new = static function ( $r ) use ( $want ) {
					return null === $want['hsts'] || array( 'max-age=' . $want['hsts'] ) === self::sent( $r );
				};
				$try = self::lines( $want ) ? GuardNgin_Htaccess::try_lines( self::lines( $want ), $new ) : true;
				if ( true !== $try ) {
					return self::say( false === $try ? 'refused' : 'unsure' );
				}
				return self::say(
					GuardNgin_Htaccess::change(
						$file,
						$text,
						self::with( $text, $want ),
						static function () use ( $was, $good ) {
							return GuardNgin_Htaccess::look( $was, $good );
						},
						// When the old file gives the same answer, a good one proves nothing about the new file.
						! $good( $was['home'] )
					)
				);
			}
		);
	}

	/**
	 * The result in words.
	 *
	 * @param string $why See GuardNgin_Htaccess::change(). refused = already in the folder for the trial.
	 * @return array ok, message.
	 */
	private static function say( $why ) {
		$all = array(
			'refused' => array( 'This server does not allow these lines. GuardNgin tried them in a folder of their own, and did not touch the file .htaccess of the website.', 90 ),
			'deaf'    => array( 'The server does not follow these lines in the file .htaccess of the website. The old file is back.', 90 ),
			'error'   => array( 'The website answered with an error after the change. The old file .htaccess came back at once.', 90 ),
			'write'   => array( 'WordPress may not write the file .htaccess. Nothing was changed.', 6 ),
			'busy'    => array( 'Another program changed the file .htaccess at the same time. Its change stays, and GuardNgin tries again later.', 6 ),
			'unsure'  => array( 'The website gave no clear answer to its own server, so nothing was changed. GuardNgin tries again later.', 6 ),
		);
		return $why ? array( 'ok' => false, 'message' => $all[ $why ][0], 'later' => $all[ $why ][1] ) + ( 'unsure' === $why ? array( 'unsure' => true ) : array() ) : array( 'ok' => true, 'message' => '' );
	}

	/**
	 * Hide the version of PHP.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function hide_php() {
		$r = self::write( array( 'php' => true ) );
		return $r['ok'] ? array( 'ok' => true, 'message' => 'The website does not show its PHP version any more. Tested on the website.', 'old' => array(), 'new' => array() ) : $r;
	}

	/**
	 * Switch HSTS on, or make it longer. All conditions are looked at again.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function hsts() {
		$from = GuardNgin_Htaccess::now();
		$age  = self::here( GuardNgin_Htaccess::read( self::file() ) )['hsts'];
		$home = GuardNgin_Htaccess::ask( home_url( '/' ), 1 );
		$wait = self::not_ready( $home );
		if ( ! $wait && null === $age && ( self::sent( $home ) || self::foreign() ) ) {
			$wait = 'The server or a plugin sends it already.';
		}
		if ( ! $wait && $age && ( ! self::due( $age ) || self::due( $age ) > time() ) ) {
			$wait = 'It is too early to make it longer.';
		}
		if ( $wait ) {
			return array( 'ok' => false, 'message' => 'Nothing was changed. ' . $wait, 'later' => 1 );
		}
		if ( GuardNgin_Htaccess::now() - $from > 10 ) {
			return self::say( 'unsure' ); // The test after the change needs time too, and PHP may be stopped.
		}
		$next = self::after( $age );
		$r    = self::write( array( 'hsts' => $next ) );
		if ( ! $r['ok'] ) {
			return $r;
		}
		self::remember( array( 'since' => time(), 'zero' => 0 ) );
		return array( 'ok' => true, 'message' => 'HSTS is on, for ' . self::words( $next ) . ': browsers open this website only with https. Tested on the website.', 'old' => array(), 'new' => array() );
	}

	/**
	 * The way out is over: the line goes.
	 *
	 * @return array ok, message.
	 */
	public static function hsts_end() {
		if ( 0 !== self::here( GuardNgin_Htaccess::read( self::file() ) )['hsts'] || self::state( 'zero' ) > time() - self::OUT * DAY_IN_SECONDS ) {
			return array( 'ok' => false, 'message' => 'It is too early for that.', 'later' => 1 );
		}
		$r = self::write( array( 'hsts' => null ) );
		if ( $r['ok'] ) {
			self::remember( array( 'since' => 0, 'zero' => 0 ) );
			$r['message'] = 'The line for HSTS is out of the file .htaccess.';
		}
		return $r;
	}

	/**
	 * Undo of a person.
	 *
	 * @param string $fix hide-php or hsts.
	 * @return array ok, message.
	 */
	public static function undo( $fix ) {
		$here = self::here( GuardNgin_Htaccess::read( self::file() ) );
		if ( 'hide-php' === $fix ? ! $here['php'] : ! $here['hsts'] ) {
			return array( 'ok' => false, 'message' => 'The line is not there any more. Nothing was changed.' );
		}
		$r = self::write( 'hide-php' === $fix ? array( 'php' => false ) : array( 'hsts' => 0 ) );
		if ( ! $r['ok'] ) {
			return array( 'ok' => false, 'message' => $r['message'] );
		}
		if ( 'hide-php' === $fix ) {
			return array( 'ok' => true, 'message' => 'The lines about PHP are out of the file .htaccess.' );
		}
		self::remember( array( 'since' => 0, 'zero' => time() ) );
		return array( 'ok' => true, 'message' => 'HSTS is being switched off. Browsers remember it, so the website tells them for ' . self::OUT . ' days to forget it. A browser that does not come back in that time keeps it for up to ' . self::words( $here['hsts'] ) . '. Keep https working.' );
	}

	/**
	 * GuardNgin is switched off or deleted: its part goes, without a question to the website. No page needs these lines to
	 * open. Nobody would take a line "forget HSTS" out later, so there is none.
	 *
	 * @return int How long browsers can still remember HSTS, in seconds.
	 */
	public static function leave() {
		if ( is_multisite() && ! is_main_site() ) {
			return 0;
		}
		GuardNgin_Htaccess::back();
		$file = self::file();
		$text = GuardNgin_Htaccess::read( $file );
		$age  = 0;
		if ( is_string( $text ) && ! is_link( $file ) && '' !== self::part( $text ) ) {
			$age = (int) self::here( $text )['hsts'];
			GuardNgin_Htaccess::put( $file, self::with( $text, array( 'php' => false, 'hsts' => null ) ), $text );
		}
		delete_option( self::STATE );
		return $age;
	}
}
