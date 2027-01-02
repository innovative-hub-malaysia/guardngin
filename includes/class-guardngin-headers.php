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

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';

/**
 * Class GuardNgin_Headers
 */
class GuardNgin_Headers {

	/**
	 * Option: since = start of the step now, bad = last problem with the certificate, zero = start of the way out, other =
	 * last time that another place sent HSTS, took = GuardNgin took its line out because of that.
	 */
	const STATE = 'guardngin_headers';

	const MARK = 'GuardNgin headers';

	/**
	 * Ways to write the line. Both only count when nobody else sends the header, so a value of somebody else is never
	 * replaced. A server that knows neither gets no line: a plain one would hide what somebody else sends, for good.
	 */
	const HOW = array(
		''      => 'Header set %s "%s" "expr=-z %%{resp:%s}"',
		'empty' => 'Header always setifempty %s "%s"',
	);

	const HSTS = 'Strict-Transport-Security';

	/** How long browsers remember it => days until the next step. */
	const STEPS = array( 86400 => 7, 2592000 => 30, 31536000 => 0 );

	/** Days that browsers are told to forget it, before the line goes. */
	const OUT = 30;

	/** Days that the certificate must be valid. */
	const DAYS = 14;

	/** What such a server means for HSTS. Nobody has to do anything. */
	const UNSAFE = 'This server does not understand the lines that leave HSTS of somebody else alone.';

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
	 * @param array $want php (hide its version), hsts (seconds, null = no line), how (a key of HOW, only when it is not '').
	 * @return array Empty when nothing is wanted.
	 */
	public static function lines( $want ) {
		$lines = array_merge(
			$want['php'] ? array( 'Header unset X-Powered-By', 'Header always unset X-Powered-By' ) : array(),
			null === $want['hsts'] ? array() : array( self::line( self::HSTS, 'max-age=' . $want['hsts'], empty( $want['how'] ) ? '' : $want['how'] ) )
		);
		return $lines ? array_merge( array( '<IfModule mod_headers.c>' ), $lines, array( '</IfModule>' ) ) : array();
	}

	/**
	 * A line that sets a header.
	 *
	 * @param string $name  Header.
	 * @param string $value Value.
	 * @param string $how   A key of HOW.
	 * @return string
	 */
	private static function line( $name, $value, $how ) {
		return sprintf( self::HOW[ $how ], $name, $value, $name );
	}

	/**
	 * What is in the file now?
	 *
	 * @param string|null|false $text Content.
	 * @return array See lines().
	 */
	public static function here( $text ) {
		$part = self::part( (string) $text );
		$out  = array(
			'php'  => false !== strpos( $part, 'Header unset X-Powered-By' ),
			'hsts' => preg_match( '~^[ \t]*Header (.*?)' . self::HSTS . ' "max-age=(\d+)"~m', $part, $m ) ? (int) $m[2] : null,
		);
		$how  = $m ? array( 'always setifempty ' => 'empty' ) : array();
		return isset( $how[ $m ? $m[1] : '' ] ) ? $out + array( 'how' => $how[ $m[1] ] ) : $out;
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
		// Also after a last sign CR without LF: "\n" would make one line end of both, and then the CR goes with it on the way back.
		$eol   = false !== strpos( $old ? $m[0][0] : $text, "\r\n" ) || ( ! $old && "\r" === substr( $text, -1 ) ) ? "\r\n" : "\n";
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
	 * The own lines as they were before a change. Only those that are still as the change wrote them.
	 *
	 * @param string $text Content of now.
	 * @param array  $was  See here(), before the change.
	 * @param array  $set  See here(), after it.
	 * @param string $old  Content before the change.
	 * @return string|false False = the own lines cannot be told from those of somebody else.
	 */
	public static function back_to( $text, $was, $set, $old = '' ) {
		if ( '' === self::part( $text ) || ! self::has_pair( $text ) ) {
			return self::pick_out( $text, $was, $set, $old );
		}
		$here = self::here( $text );
		$want = $here;
		if ( $here['php'] === $set['php'] ) {
			$want['php'] = $was['php'];
		}
		if ( $here['hsts'] === $set['hsts'] ) {
			$want = array( 'php' => $want['php'], 'hsts' => $was['hsts'] ) + ( isset( $was['how'] ) ? array( 'how' => $was['how'] ) : array() );
		}
		if ( $want === $here ) {
			return $text;
		}
		return self::has_others( $text ) ? self::strip( $text, $here['php'] && ! $want['php'], $here['hsts'] !== $want['hsts'] ) : self::with( $text, $want );
	}

	/**
	 * The markers are damaged: somebody wrote right behind the last one, because the file had no line end there, or took one
	 * away. The lines of the change still have to go, because nobody has tested them.
	 *
	 * @param string $text Content of now.
	 * @param array  $was  See back_to().
	 * @param array  $set  See back_to().
	 * @param string $old  See back_to().
	 * @return string|false See back_to().
	 */
	private static function pick_out( $text, $was, $set, $old ) {
		$new  = array_diff( self::lines( $set ), self::lines( $was ), array( '<IfModule mod_headers.c>', '</IfModule>' ) );
		$here = array_count_values( array_map( 'trim', explode( "\n", $text ) ) );
		if ( ! array_intersect_key( $here, array_flip( $new ) ) ) {
			return $text;
		}
		$end  = '# END ' . self::MARK;
		$rule = '~^[ \t]*# BEGIN ' . self::MARK . '[ \t]*(\r?\n)';
		foreach ( self::lines( $set ) as $line ) {
			$rule .= '[ \t]*' . preg_quote( $line, '~' ) . '[ \t]*\r?\n';
		}
		if ( 1 === substr_count( $text, '# BEGIN ' . self::MARK ) && 1 === substr_count( $text, $end ) && preg_match( $rule . '[ \t]*' . $end . '([^\r\n]*)~m', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			$eol  = $m[1][0];
			$rest = ltrim( $m[2][0] );
			$part = self::lines( $was ) ? implode( $eol, array_merge( array( '# BEGIN ' . self::MARK ), self::lines( $was ), array( $end ) ) ) : '';
			// A comment gets a line of its own. Anything else is a comment only because it stands behind the marker: it stays
			// there, because nobody has tested what it does.
			if ( '' === $rest || '#' === $rest[0] ) {
				$part .= ( '' === $part ? '' : $eol ) . $m[2][0];
			} else {
				$part = ( '' === $part ? $end : $part ) . $m[2][0];
			}
			return substr_replace( $text, $part, $m[0][1], strlen( $m[0][0] ) );
		}
		// One by one: a line that is there once, and was not there before, came with the change.
		$before = array_count_values( array_map( 'trim', explode( "\n", $old ) ) );
		foreach ( $new as $line ) {
			if ( isset( $here[ $line ] ) && ( $here[ $line ] > 1 || isset( $before[ $line ] ) ) ) {
				return false;
			}
		}
		$out = '';
		foreach ( preg_split( '~(?<=\n)~', $text ) as $line ) {
			$out .= in_array( trim( $line ), $new, true ) ? '' : $line;
		}
		return $out;
	}

	/**
	 * Did somebody else write lines between the markers?
	 *
	 * @param string $text Content.
	 * @return bool
	 */
	private static function has_others( $text ) {
		return (bool) array_diff( array_filter( array_map( 'trim', explode( "\n", self::part( $text ) ) ) ), self::lines( self::here( $text ) ) );
	}

	/**
	 * The content without own lines. What somebody else wrote between the markers stays.
	 *
	 * @param string $text Content.
	 * @param bool   $php  Without the lines about PHP.
	 * @param bool   $hsts Without the line for HSTS.
	 * @param bool   $all  Without the markers too.
	 * @return string|null Null = the markers are not one pair.
	 */
	private static function strip( $text, $php, $hsts, $all = false ) {
		if ( ! self::has_pair( $text ) ) {
			return null;
		}
		if ( ! self::has_others( $text ) ) {
			$here = self::here( $text );
			return self::with( $text, array( 'php' => $here['php'] && ! $php, 'hsts' => $hsts ? null : $here['hsts'] ) + $here );
		}
		preg_match( '~^[ \t]*# BEGIN ' . self::MARK . '[ \t]*\r?\n.*?^[ \t]*# END ' . self::MARK . '[ \t]*(\r?\n|\z)~ms', $text, $m, PREG_OFFSET_CAPTURE );
		$own = array_merge(
			$php ? self::lines( array( 'php' => true, 'hsts' => null ) ) : array(),
			$hsts ? self::lines( array( 'php' => false ) + self::here( $text ) ) : array(),
			$all ? array( '# BEGIN ' . self::MARK, '# END ' . self::MARK ) : array()
		);
		$out = '';
		foreach ( preg_split( '~(?<=\n)~', $m[0][0] ) as $line ) {
			// The lines IfModule stay: they are around what somebody else wrote.
			$out .= in_array( trim( $line ), $own, true ) && '<' !== substr( trim( $line ), 0, 1 ) ? '' : $line;
		}
		return substr_replace( $text, $out, $m[0][1], strlen( $m[0][0] ) );
	}

	/**
	 * Are the markers one pair, or not there at all?
	 *
	 * @param string $text Content.
	 * @return bool
	 */
	private static function has_pair( $text ) {
		return ! preg_match_all( '~# (BEGIN|END) ' . self::MARK . '~', $text, $m ) || ( array( 'BEGIN', 'END' ) === $m[1] && '' !== self::part( $text ) );
	}

	/**
	 * The own line for HSTS when the markers are damaged. Nobody else writes it with these conditions.
	 *
	 * @param string $text Content.
	 * @return int|null Seconds, null = there is none, or the markers are right.
	 */
	private static function loose( $text ) {
		if ( self::has_pair( $text ) ) {
			return null;
		}
		foreach ( array_keys( self::HOW ) as $how ) {
			$line = preg_quote( self::line( self::HSTS, 'max-age=0', $how ), '~' );
			$line = str_replace( preg_quote( 'max-age=0', '~' ), 'max-age=(\d+)', $line );
			if ( preg_match( '~^[ \t]*' . $line . '[ \t]*\r?$~m', $text, $m ) ) {
				return (int) $m[1];
			}
		}
		return null;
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
		if ( GuardNgin_Lock::fresh( GuardNgin_Htaccess::OPEN ) ) {
			return 'An earlier change of the file .htaccess is not finished yet.';
		}
		if ( ! self::has_pair( $text ) ) {
			return 'The markers "BEGIN GuardNgin headers" and "END GuardNgin headers" in the file .htaccess are not one pair.';
		}
		if ( self::has_others( $text ) ) {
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
	 * The HSTS of somebody else: the server, a plugin, or other lines in the same file. The own line never hides it.
	 *
	 * @param array $r Answer.
	 * @return array Texts.
	 */
	private static function others( $r ) {
		$text = (string) GuardNgin_Htaccess::read( self::file() );
		$age  = self::here( $text )['hsts'];
		$age  = null === $age ? self::loose( $text ) : $age;
		$sent = array_filter( self::sent( $r ), 'strlen' );
		$own  = null === $age ? false : array_search( 'max-age=' . $age, $sent, true );
		if ( false !== $own ) {
			unset( $sent[ $own ] );
		}
		if ( $sent ) {
			self::remember( array( 'other' => time() ) );
		}
		return array_values( $sent );
	}

	/**
	 * A line for HSTS of somebody else in the same file. It can have a condition, so it does not have to be sent.
	 *
	 * @return string Its value, empty when there is none.
	 */
	private static function in_file() {
		$text = (string) GuardNgin_Htaccess::read( self::file() );
		$rest = self::strip( $text, true, true );
		preg_match_all( '~^[ \t]*Header[ \t]+(?:(?:always|onsuccess)[ \t]+)?(\w+)[ \t]+"?' . self::HSTS . '\b"?[ \t]+(?:"([^"\r\n]*)"|([^\s"]+))~mi', null === $rest ? $text : $rest, $all, PREG_SET_ORDER );
		foreach ( $all as $m ) {
			if ( 'unset' !== strtolower( $m[1] ) && '' !== trim( end( $m ) ) ) {
				return trim( end( $m ) );
			}
		}
		return '';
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
		if ( ! GuardNgin_Site::readonly() ) {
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
			return 'The website still uses http. That comes first.';
		}
		if ( GuardNgin_Https::since() > time() - WEEK_IN_SECONDS ) {
			return 'The website has https on every page for less than 7 days.';
		}
		if ( is_multisite() ) {
			return 'This is a network, and the line would count for the addresses of all its websites.';
		}
		$near = self::neighbours();
		if ( null === $near ) {
			return 'GuardNgin may not look whether another website is in a folder of this one. The line would count for that one too.';
		}
		if ( $near ) {
			return 'Another website is in a folder of this one, and the line would count for that one too.';
		}
		if ( isset( $url['path'] ) && '' !== trim( $url['path'], '/' ) ) {
			return 'This website is in a folder of its address, and the line would count for everything under the same name.';
		}
		if ( self::state( 'other' ) > time() - WEEK_IN_SECONDS ) {
			return 'Another place sent it in the last 7 days.';
		}
		$days = GuardNgin_Steps::step(
			'certificate',
			static function () use ( $url ) {
				return call_user_func( self::$days ? self::$days : array( GuardNgin_Runner::load( 'security' ), 'ssl_days' ), $url['host'], isset( $url['port'] ) ? $url['port'] : 443 );
			},
			9
		);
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
		return GuardNgin_Https::pages_lead( strtolower( $url['host'] ) ) ? '' : 'http does not go to the same name with https on every page.';
	}

	/**
	 * Is there another website in a folder of this one? The server uses the .htaccess of the public folder for it too.
	 *
	 * @return bool|null Null = PHP may not look there.
	 */
	private static function neighbours() {
		$root = dirname( self::file() ) . '/';
		if ( GuardNgin_Sight::dark( $root ) ) {
			return null;
		}
		foreach ( GuardNgin_Sight::names( $root ) as $name ) {
			if ( '.' !== $name[0] && is_dir( $root . $name ) && trailingslashit( wp_normalize_path( ABSPATH ) ) !== $root . $name . '/' && ( is_file( $root . $name . '/wp-load.php' ) || preg_match( '~^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$~i', $name ) ) ) {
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
		$home = GuardNgin_Htaccess::page( home_url( '/' ), null, 1 );
		$here = self::here( GuardNgin_Htaccess::read( self::file() ) );
		$no   = self::blocked();
		return array_merge( array_values( array_filter( array( self::php_point( $home, $here, $no ), self::hsts_point( $home, $here, $no ) ) ) ), self::damage() );
	}

	/**
	 * Is there something of GuardNgin in the file that it cannot put in order by itself?
	 *
	 * @return array Items.
	 */
	private static function damage() {
		$t    = 'GuardNgin_Tools';
		$open = GuardNgin_Htaccess::is_left() && self::file() === GuardNgin_Htaccess::stuck_file();
		$text = (string) GuardNgin_Htaccess::read( self::file() );
		if ( ! $open && self::has_pair( $text ) && ! GuardNgin_Https::is_damaged( $text ) ) {
			return array();
		}
		$marks = '"# BEGIN GuardNgin ..." and "# END GuardNgin ..."';
		return array(
			$t::item( 'security-htaccess', 'ask', $open ? 'The file .htaccess could not be put back after a test' : 'The part of GuardNgin in the file .htaccess is damaged', ( $open ? 'Lines that were not tested can still be in it. The old content is beside it, in ' . basename( self::file() ) . '.guardngin. ' : '' ) . 'Ask the hosting company to open .htaccess in the public folder: the lines between ' . $marks . ' can go, and these two lines too. Text behind an "# END GuardNgin ..." belongs to somebody else and needs a line of its own. Until then GuardNgin changes nothing in this file.' ),
		);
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
			return $t::item( 'security-php-version', 'info', 'Does the website show its PHP version? It could not be looked at', 'The home page ' . $t::answer( $home ) . '. GuardNgin looks again next night.' ) + array( 'unknown' => 'try' );
		}
		if ( ! self::shows_php( $home ) ) {
			return $t::item( 'security-php-version', 'ok', 'The website does not show its PHP version', $here['php'] ? 'GuardNgin takes it out of every answer, with two lines in the file .htaccess.' : '' );
		}
		$off = GuardNgin_Fix_Log::off( 'hide-php' );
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
	 * @return array|null Item.
	 */
	private static function hsts_point( $home, $here, $no ) {
		$t    = 'GuardNgin_Tools';
		$what = 'With HSTS a browser remembers that this website has https, and never opens it without. ';
		$sent = self::sent( $home );
		$age  = $here['hsts'];
		$else = self::others( $home );
		if ( null === $age ) {
			if ( $else ) {
				return $t::item( 'security-hsts', 'ok', 'HSTS is on', $what . ( self::state( 'took' ) ? 'Another place sends it now, so GuardNgin took its own line out: ' : 'Another place sends it already, so GuardNgin leaves it alone: ' ) . implode( ' and ', $else ) . '.' . ( 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ) ? '' : ' Browsers that know it open this website only with https already.' ) );
			}
			$loose = self::loose( (string) GuardNgin_Htaccess::read( self::file() ) );
			if ( null !== $loose ) {
				return $t::item( 'security-hsts', 'info', 'HSTS: a line of GuardNgin has lost its marker', $what . 'The line in .htaccess says: max-age=' . $loose . '. GuardNgin wrote it, but cannot change it any more. See the point about .htaccess.' );
			}
			$line = 200 === $home['code'] ? self::in_file() : '';
			if ( '' !== $line ) {
				return $t::item( 'security-hsts', 'info', 'There is an HSTS line in .htaccess, but the website does not send it', $what . 'The line says: ' . $line . '. It is not from GuardNgin, so it stays as it is, and GuardNgin adds none of its own.' );
			}
			if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
				return null; // One cause, one point: the website still uses http.
			}
			$wait = self::not_ready( $home );
			if ( $wait ) {
				return $t::item( 'security-hsts', 'info', 'HSTS is not on yet', $what . 'GuardNgin does not switch it on now: ' . $wait );
			}
			$off = GuardNgin_Fix_Log::off( 'hsts' );
			if ( ! $no && $off && 'failed' === $off['why'] && 0 === strpos( $off['message'], self::UNSAFE ) ) {
				return $t::item( 'security-hsts', 'info', 'This server does not let GuardNgin switch HSTS on safely', $what . self::UNSAFE . ' So GuardNgin leaves it off. The website works without it.' );
			}
			$why = $no ? $no : ( $off && 'failed' === $off['why'] ? $off['message'] : '' );
			if ( $why ) {
				return $t::item( 'security-hsts', 'ask', 'HSTS could not be switched on', $what . $why . ' Ask the hosting company to send this with every page: Strict-Transport-Security: max-age=86400. After some weeks without a problem it can be 31536000.' );
			}
			return $t::item( 'security-hsts', 'fix', 'HSTS is not on', $what . 'GuardNgin switches it on for 1 day first, and makes it longer after some weeks without a problem.', 'hsts' );
		}
		if ( $else ) {
			return $t::item( 'security-hsts', 'fix', 'HSTS comes from two places', 'Another place sends it now: ' . implode( ' and ', $else ) . '. GuardNgin takes its own line out of the file .htaccess, so that only the other one counts.', 'hsts-end' );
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
		if ( ! self::due( $age ) ) {
			return $t::item( 'security-hsts', 'ok', $say, $what );
		}
		$wait = self::not_ready( $home );
		$due  = self::due( $age ); // A problem of now has moved it.
		$off  = GuardNgin_Fix_Log::off( 'hsts' );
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
				$plan = GuardNgin_Steps::part(
					'before',
					static function () use ( $change ) {
						return self::plan( $change );
					}
				);
				if ( isset( $plan['ok'] ) ) {
					return $plan;
				}
				$text = base64_decode( $plan['text'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				$want = $plan['want'];
				$good = self::is_sent( self::here( $text ), $want );
				return self::say(
					GuardNgin_Htaccess::change(
						self::file(),
						$text,
						self::with( $text, $want ),
						static function () use ( $plan, $good ) {
							return GuardNgin_Htaccess::look( $plan['was'], $good );
						},
						// When the old file gives the same answer, a good one proves nothing about the new file.
						! $good( $plan['was']['home'] )
					)
				);
			}
		);
	}

	/**
	 * Does the home page send what the new lines give?
	 *
	 * @param array $had  Lines before, see here().
	 * @param array $want Lines after it.
	 * @return callable Gets the home page.
	 */
	private static function is_sent( $had, $want ) {
		return static function ( $r ) use ( $had, $want ) {
			if ( $want['hsts'] !== $had['hsts'] ) {
				$sent = self::sent( $r );
				if ( null !== $had['hsts'] && in_array( 'max-age=' . $had['hsts'], $sent, true ) ) {
					return false;
				}
				// "0" is the way out: another place that sends something does not make it worse.
				if ( null !== $want['hsts'] && ( $want['hsts'] ? array( 'max-age=' . $want['hsts'] ) !== $sent : ! in_array( 'max-age=0', $sent, true ) ) ) {
					return false;
				}
			}
			return ! $want['php'] || ! self::shows_php( $r );
		};
	}

	/**
	 * Everything before a change: may the file be changed, what is the website like, and does the server know the lines?
	 *
	 * @param array $change See write().
	 * @return array text, want, was, or ok and message: then nothing is changed.
	 */
	private static function plan( $change ) {
		GuardNgin_Htaccess::stuck(); // Tries to finish it first.
		$no   = self::blocked();
		$text = GuardNgin_Htaccess::read( self::file() );
		if ( $no || ! is_string( $text ) ) {
			return array( 'ok' => false, 'message' => $no . ' Nothing was changed.', 'later' => true );
		}
		$had  = self::here( $text );
		$want = array_merge( $had, $change );
		$new  = null !== $want['hsts'] && null === $had['hsts'];
		$was  = GuardNgin_Htaccess::look();
		$slow = GuardNgin_Steps::too_slow();
		if ( $slow ) {
			return array( 'ok' => false, 'message' => 'Nothing was changed. ' . $slow, 'later' => 1 );
		}
		if ( ! $was ) {
			return self::say( 'unsure' );
		}
		// Lines of the same kind are at work already: only a new kind needs a trial.
		if ( $new || ( $want['php'] && ! $had['php'] ) ) {
			$other = false;
			foreach ( $new ? array_keys( self::HOW ) : array( null ) as $how ) {
				if ( null !== $how ) {
					unset( $want['how'] );
					$want += $how ? array( 'how' => $how ) : array();
				}
				$try = self::try_way( $want, $new, $other );
				if ( false !== $try || $other ) {
					break;
				}
			}
			if ( true !== $try ) {
				return self::say( $other ? 'other' : ( false === $try ? ( $new ? 'unsafe' : 'refused' ) : 'late' ) );
			}
		}
		return array( 'text' => base64_encode( $text ), 'want' => $want, 'was' => $was ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- any bytes must survive the database.
	}

	/**
	 * Try the lines in a folder of their own.
	 *
	 * The folder still has the lines of the public folder above it, so there it only counts what comes new. For HSTS there
	 * is a second header with a value that must stay: a server can accept the line and not know its condition.
	 *
	 * @param array $want  See lines().
	 * @param bool  $new   Does the line for HSTS come new?
	 * @param bool  $other Becomes true when somebody else sends HSTS there.
	 * @return bool|null See GuardNgin_Htaccess::try_lines().
	 */
	private static function try_way( $want, $new, &$other ) {
		$how   = empty( $want['how'] ) ? '' : $want['how'];
		$keep  = 'X-GuardNgin-Keep';
		$lines = self::lines( $want );
		if ( $new ) {
			$first = 'empty' === $how ? 'Header always set ' : 'Header set ';
			$lines = array_merge( $lines, array( '<IfModule mod_headers.c>', $first . $keep . ' "first"', self::line( $keep, 'second', $how ), '</IfModule>' ) );
		}
		return GuardNgin_Htaccess::try_lines(
			$lines,
			static function ( $r ) use ( $want, $new, $how, $keep, &$other ) {
				if ( ! $new ) {
					return true;
				}
				$own = 'max-age=' . $want['hsts'];
				$rest = array_diff( self::sent( $r ), array( $own ) );
				// The own line, but the server does not understand it: it sends the condition as a part of the value, or nothing.
				$odd = array_filter(
					$rest,
					static function ( $value ) {
						return '' === trim( $value ) || false !== stripos( $value, 'expr=' ) || false !== strpos( $value, 'resp:' );
					}
				);
				if ( count( $rest ) > count( $odd ) ) {
					$other = true;
					return null;
				}
				if ( $odd ) {
					return false;
				}
				return array( $own ) === self::sent( $r ) && array( 'first' ) === GuardNgin_Htaccess::header( $r, strtolower( $keep ) );
			}
		);
	}

	/**
	 * Take own lines out without a question to the website. No page needs them to open.
	 *
	 * @param bool $php  The lines about PHP.
	 * @param bool $hsts The line for HSTS.
	 * @param bool $all  GuardNgin leaves: the markers too.
	 * @return bool Are they out?
	 */
	private static function out( $php, $hsts, $all = false ) {
		$file = self::file();
		for ( $n = 0; $n < 3; $n++ ) {
			$text = GuardNgin_Htaccess::read( $file );
			if ( null === $text ) {
				return true;
			}
			$new = is_string( $text ) && false === GuardNgin_Sight::ask( 'is_link', $file ) ? self::strip( $text, $php, $hsts, $all ) : null;
			if ( null === $new ) {
				return false;
			}
			if ( $new === $text || GuardNgin_Htaccess::put( $file, $new, $text ) ) {
				return true;
			}
			usleep( 100000 ); // Somebody else writes at this moment.
		}
		return false;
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
			'unsafe'  => array( self::UNSAFE . ' GuardNgin tried them in a folder of their own, and did not touch the file .htaccess of the website.', 90 ),
			'deaf'    => array( 'The server does not follow these lines in the file .htaccess of the website. The old file is back.', 90 ),
			'error'   => array( 'The website answered with an error after the change. The old file .htaccess came back at once.', 90 ),
			'left'    => array( 'The website was not as good as before, and the old file .htaccess could not come back completely. GuardNgin tries again. See the point about .htaccess in Security.', 6 ),
			'write'   => array( 'WordPress may not write the file .htaccess. Nothing was changed.', 6 ),
			'busy'    => array( 'Another program changed the file .htaccess at the same time. Its change stays, and GuardNgin tries again later.', 6 ),
			'unsure'  => array( 'The website gave no clear answer to its own server, so nothing was changed. GuardNgin tries again later.', 6 ),
			'late'    => array( 'The server did not show in time that it reads a new file .htaccess, so nothing was changed. GuardNgin tries again tomorrow. When this text is still here after a week, ask the hosting company if the server follows the file .htaccess at all.', 1 ),
			'seldom'  => array( GuardNgin_Htaccess::SELDOM, 6 ),
			'other'   => array( 'Another place sends HSTS already, so nothing was changed.', 1 ),
		);
		return $why ? array( 'ok' => false, 'why' => $why, 'message' => $all[ $why ][0], 'later' => $all[ $why ][1] ) + ( in_array( $why, array( 'unsure', 'late' ), true ) ? array( 'unsure' => true ) : array() ) : array( 'ok' => true, 'message' => '' );
	}

	/**
	 * Hide the version of PHP.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function hide_php() {
		$r = GuardNgin_Htaccess::work(
			'hide-php',
			static function () {
				return self::write( array( 'php' => true ) );
			}
		);
		return $r['ok'] ? array( 'ok' => true, 'message' => 'The website does not show its PHP version any more. Tested on the website.', 'old' => array(), 'new' => array() ) : $r;
	}

	/**
	 * Switch HSTS on, or make it longer. All conditions are looked at again.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function hsts() {
		return GuardNgin_Htaccess::work(
			'hsts',
			static function () {
				$next = GuardNgin_Steps::part( 'ready', array( __CLASS__, 'next' ) );
				if ( is_string( $next ) ) {
					return array( 'ok' => false, 'message' => 'Nothing was changed. ' . $next, 'later' => 1 );
				}
				$r = self::write( array( 'hsts' => $next ) );
				if ( ! $r['ok'] ) {
					return $r;
				}
				self::remember( array( 'since' => time(), 'zero' => 0, 'took' => 0, 'other' => 0 ) );
				return array( 'ok' => true, 'message' => 'HSTS is on, for ' . self::words( $next ) . ': browsers open this website only with https. Tested on the website.', 'old' => array(), 'new' => array() );
			}
		);
	}

	/**
	 * May HSTS start or get longer now, and for how long?
	 *
	 * @return int|string Seconds, or the reason against it.
	 */
	public static function next() {
		$age  = self::here( GuardNgin_Htaccess::read( self::file() ) )['hsts'];
		$home = GuardNgin_Htaccess::page( home_url( '/' ), null, 1 );
		$slow = GuardNgin_Steps::too_slow();
		if ( $slow ) {
			return $slow;
		}
		$else = self::others( $home );
		$line = null === $age ? self::in_file() : '';
		$wait = $else ? 'Another place sends it already: ' . implode( ' and ', $else ) . '.' : ( '' === $line ? self::not_ready( $home ) : 'There is an HSTS line in the file .htaccess already: ' . $line . '.' );
		if ( ! $wait && $age && ( ! self::due( $age ) || self::due( $age ) > time() ) ) {
			$wait = 'It is too early to make it longer.';
		}
		return $wait ? $wait : self::after( $age );
	}

	/**
	 * The line goes: the way out is over, or another place sends HSTS now. Then "forget it" would switch off that one too.
	 *
	 * @return array ok, message.
	 */
	public static function hsts_end() {
		return GuardNgin_Htaccess::timed(
			static function () {
				$age = self::here( GuardNgin_Htaccess::read( self::file() ) )['hsts'];
				if ( null === $age ) {
					return array( 'ok' => false, 'message' => 'GuardNgin found no line of its own for HSTS in the file .htaccess. Nothing was changed.' );
				}
				$else = self::others( GuardNgin_Htaccess::page( home_url( '/' ), null, 1 ) );
				if ( ! $else && ( 0 !== $age || self::state( 'zero' ) > time() - self::OUT * DAY_IN_SECONDS ) ) {
					return array( 'ok' => false, 'message' => 'It is too early for that.', 'later' => 1 );
				}
				$r = self::write( array( 'hsts' => null ) );
				if ( ! $r['ok'] && self::out( false, true ) ) {
					$r = array( 'ok' => true );
				}
				if ( $r['ok'] ) {
					self::remember( array( 'since' => 0, 'zero' => 0, 'took' => $else ? time() : 0 ) );
					$r['message'] = $else ? 'Another place sends HSTS now, so GuardNgin took its own line out. The other one: ' . implode( ' and ', $else ) . '.' : 'The line for HSTS is out of the file .htaccess.';
				}
				return $r;
			}
		);
	}

	/**
	 * Undo of a person. The line always goes, also when the website gives no clear answer.
	 *
	 * @param string $fix hide-php or hsts.
	 * @return array ok, message.
	 */
	public static function undo( $fix ) {
		return GuardNgin_Htaccess::timed(
			static function () use ( $fix ) {
				$php  = 'hide-php' === $fix;
				$here = self::here( GuardNgin_Htaccess::read( self::file() ) );
				if ( ! self::has_pair( (string) GuardNgin_Htaccess::read( self::file() ) ) ) {
					return array( 'ok' => false, 'message' => 'The part of GuardNgin in the file .htaccess is damaged, so GuardNgin cannot take its lines out. Nothing was changed. A person has to look: see the point about .htaccess in Security.' );
				}
				if ( $php ? ! $here['php'] : ! $here['hsts'] ) {
					return array( 'ok' => false, 'message' => 'The line is not there any more. Nothing was changed.' );
				}
				$else = $php ? array() : self::others( GuardNgin_Htaccess::page( home_url( '/' ), null, 1 ) );
				$zero = ! $php && ! $else;
				$r    = self::write( $php ? array( 'php' => false ) : array( 'hsts' => $zero ? 0 : null ) );
				if ( ! $r['ok'] ) {
					// Without the whole test: a page never needs these lines.
					$bad  = 'error' === ( isset( $r['why'] ) ? $r['why'] : '' );
					$zero = $zero && ! $bad && self::forget();
					if ( $bad || ( ! $zero && ! self::out( $php, ! $php ) ) ) {
						return array( 'ok' => false, 'message' => $r['message'] );
					}
				}
				if ( $php ) {
					return array( 'ok' => true, 'message' => 'The lines about PHP are out of the file .htaccess.' );
				}
				self::remember( array( 'since' => 0, 'zero' => $zero ? time() : 0 ) );
				if ( $else ) {
					return array( 'ok' => true, 'message' => 'The line of GuardNgin is out of the file .htaccess. Another place still sends HSTS: ' . implode( ' and ', $else ) . '. So browsers go on to open this website only with https.' );
				}
				$keep = 'keeps it for up to ' . self::words( $here['hsts'] ) . '. Keep https working.';
				return array( 'ok' => true, 'message' => $zero ? 'HSTS is being switched off. Browsers remember it, so the website tells them for ' . self::OUT . ' days to forget it. A browser that does not come back in that time ' . $keep : 'The line for HSTS is out of the file .htaccess. The website could not tell browsers to forget it, so a browser that was here ' . $keep );
			}
		);
	}

	/**
	 * A slow website has no time for the whole test in one request. The line for HSTS works already, so only its value
	 * becomes "forget it".
	 *
	 * @return bool Is it in the file, and does the website not answer with an error?
	 */
	private static function forget() {
		GuardNgin_Htaccess::stuck();
		$text = GuardNgin_Htaccess::read( self::file() );
		return ! self::blocked() && is_string( $text )
			&& GuardNgin_Htaccess::put( self::file(), self::with( $text, array( 'hsts' => 0 ) + self::here( $text ) ), $text )
			&& GuardNgin_Htaccess::ask( home_url( '/' ) )['code'] < 500;
	}

	/**
	 * GuardNgin is switched off or deleted: its part goes, without a question to the website. No page needs these lines to
	 * open. Nobody would take a line "forget HSTS" out later, so there is none. Lines of somebody else stay.
	 *
	 * @return array age (how long browsers can still remember HSTS, in seconds), left (a file that still has own lines, or
	 *               empty), others (did somebody else write between the markers?).
	 */
	public static function leave() {
		$say = array( 'age' => 0, 'left' => '', 'others' => false );
		if ( is_multisite() && ! is_main_site() ) {
			return $say;
		}
		$back = GuardNgin_Htaccess::back();
		$text = (string) GuardNgin_Htaccess::read( self::file() );
		if ( ! self::has_pair( $text ) || false !== strpos( $text, '# BEGIN ' . self::MARK ) ) {
			$say = array( 'age' => (int) ( self::has_pair( $text ) ? self::here( $text )['hsts'] : self::loose( $text ) ), 'left' => '', 'others' => self::has_others( $text ) );
			if ( ! self::out( true, true, true ) ) {
				$say['left'] = self::file();
			}
		}
		if ( ! $back && self::file() === GuardNgin_Htaccess::stuck_file() ) {
			$say['left'] = self::file();
		}
		$say['left'] || delete_option( self::STATE );
		return $say;
	}
}
