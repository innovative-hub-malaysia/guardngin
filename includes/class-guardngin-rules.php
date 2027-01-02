<?php
/**
 * Rules in uploads/.htaccess: no PHP file opens there, and browsers get the WebP copy of a picture. With one of them the
 * server does not follow the rewrite rules of the public folder for uploads any more, so the rule of GuardNgin for https
 * is there once more, as a third one that never stands alone.
 *
 * A rule only stays when it works on the real website. Until that is proven, the old content waits in an option, and
 * it comes back when the test fails or PHP stops.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Rules
 */
class GuardNgin_Rules {

	const MARK = 'GuardNgin';

	/**
	 * Option: rule => why it is not there (server or undone) and when, "sends" = yes or no for WebP copies, "changed" = when
	 * the file was changed and nobody has seen yet that the website follows it, "newer" = when the newer lines did not work.
	 */
	const STATE = 'guardngin_rules';

	/** Option while a rule is being tested: time, old content, and a copy that was made for the test. */
	const OPEN = 'guardngin_rules_open';

	/** Seconds: how long a test may work, how long at least when the request is old already, and after how long another request puts the old content back. */
	const LIMIT = 25;
	const LEAST = 15;
	const WAIT  = 60;

	/** Seconds until a web server follows a changed .htaccess at the latest. LiteSpeed looks at the file every few seconds. */
	const SLOW = 12;

	const MIXED = 'Browsers that cannot show WebP got a WebP image: a cache or CDN in front of the website mixes them up.';
	const STUCK = 'An earlier change of uploads/.htaccess is not finished yet. Nothing was changed.';

	/** After this time a rule that did not work is tried again: the website may have moved. */
	const AGAIN = 90 * DAY_IN_SECONDS;

	/** The end also stops x.php/a, which opens x.php. */
	const PHP  = array( 'RewriteRule \.(php[0-9]?|phtml|phar)(/|$) - [F,L,NC]' );

	/**
	 * lane 155. A folder with rewrite rules of its own does not look at the rule above. These lines are handed down to every folder. The
	 * ending .pht is only here: an answer 403 for it proves that the server follows these lines too.
	 */
	const BELOW = array(
		'<FilesMatch "\.(?i:php[0-9]?|phtml|phar|pht)$">',
		'<IfModule mod_authz_core.c>',
		'Require all denied',
		'</IfModule>',
		'</FilesMatch>',
	);

	/** lane look156. The same in the older words. Some servers, such as LiteSpeed, know these better. */
	const DENY = array(
		'<FilesMatch "\.(?i:php[0-9]?|phtml|phar|pht)$">',
		'Order allow,deny',
		'Deny from all',
		'</FilesMatch>',
	);

	const WEBP = array(
		'RewriteCond %{HTTP_ACCEPT} image/webp',
		'RewriteCond %{REQUEST_FILENAME}.webp -f',
		'RewriteRule \.(png|jpe?g)$ %{REQUEST_URI}.webp [T=image/webp,E=GNWEBP:1,L,NC]',
	);

	/** The rule for https with its conditions, whatever the name of the website was then. See GuardNgin_Https::lines(). */
	const HTTPS = '~^[ \t]*RewriteCond %\{REQUEST_METHOD\} \^\(GET\|HEAD\)\$[ \t]*\r?\n(?:[ \t]*RewriteCond [^\n]*\n)+[ \t]*RewriteRule \^ https://[^\s%]*%\{REQUEST_URI\} \[R=301,L\][ \t]*(?:\r?\n|\z)~m';

	const VARY = '<FilesMatch "(?i)\.(png|jpe?g|webp)$">';

	/**
	 * Since 1.3.1. LiteSpeed remembers one type per address: after a browser without WebP it calls the copy image/jpeg, and T=
	 * and AddType do not change that. These lines only count for an answer that our rule has made.
	 */
	const TYPE = array(
		'Header set Content-Type image/webp env=GNWEBP',
		'Header set Content-Type image/webp env=REDIRECT_GNWEBP',
	);

	/** Lines that were written by hand before version 1.1.0, and the line they have now. They count, and nobody rewrites them. */
	const OLDER = array(
		'RewriteRule \.(php[0-9]?|phtml|phar)$ - [F,L,NC]' => self::PHP[0],
		'<FilesMatch "\.(png|jpe?g|webp)$">'               => self::VARY,
	);

	/**
	 * Key of the old content that this process keeps, and the end of its test.
	 *
	 * @var string
	 */
	private static $mine = '';

	/**
	 * Does the timer do it, and not a person?
	 *
	 * @var bool
	 */
	private static $auto = false;

	/**
	 * Header of a cache or CDN in front of the website, seen in an answer of this test.
	 *
	 * @var string
	 */
	private static $cdn = '';

	/**
	 * Why the rule does not stay, when the test says no.
	 *
	 * @var string
	 */
	private static $why = 'server';

	/**
	 * When must this test be over? 0 = no test.
	 *
	 * @var float
	 */
	private static $until = 0;

	/**
	 * Do the newer lines go in the block now? Otherwise a block that works keeps the lines it has.
	 *
	 * @var bool
	 */
	private static $renew = false;

	/**
	 * lane 155. Write the lines for every folder below: "require" or "deny", see GuardNgin_Below, or never (false). Null = a block that
	 * works stays as it is, and a new one gets the first of them.
	 *
	 * @var string|bool|null
	 */
	private static $below = null;

	/**
	 * Clock for the tests: array( time now, wait so many seconds ).
	 *
	 * @var array|null
	 */
	public static $clock = null;

	/**
	 * The time.
	 *
	 * @return float
	 */
	public static function now() {
		return self::$clock ? call_user_func( self::$clock[0] ) : microtime( true );
	}

	/**
	 * Wait.
	 *
	 * @param float $seconds Seconds.
	 */
	public static function pause( $seconds ) {
		self::$clock ? call_user_func( self::$clock[1], $seconds ) : usleep( (int) ( 1000000 * $seconds ) );
	}

	/**
	 * How long can the website still follow the file as it was before the last change?
	 *
	 * @return float Seconds, 0 = it follows the file of now.
	 */
	private static function left() {
		$ago = self::now() - (int) self::state( 'changed' );
		return $ago >= 0 && $ago < self::SLOW ? self::SLOW - $ago : 0;
	}

	/**
	 * For a check: an answer of the website does not count yet, because the file was changed a moment ago. Waits a little.
	 *
	 * @return bool True = come back in the next request.
	 */
	public static function settling() {
		self::left() && self::pause( min( 3, self::left() ) );
		return self::left() > 0;
	}

	/**
	 * Ask until the website follows the new file, but not longer than a slow server needs.
	 *
	 * @param callable $test Gives true or false when that is sure, null when it cannot be said, "wait" when it may come.
	 * @param bool     $new  Is a good answer a proof of the new file? When the old file could give it too, a good answer
	 *                       only counts after the time that a slow server needs. A bad one counts at once.
	 * @return bool|null
	 */
	private static function patient( $test, $new = true ) {
		$end = self::now() + self::SLOW;
		while ( true ) {
			$late = self::now() >= $end;
			$ok   = $test();
			if ( 'wait' !== $ok && ( true !== $ok || $new || $late ) ) {
				return $ok;
			}
			if ( $late ) {
				return false;
			}
			if ( self::$until - self::now() < 2 ) {
				return null; // The questions before took too long: that says nothing about the server.
			}
			self::pause( $new ? 1 : max( 1, min( 3, $end - self::now() ) ) );
		}
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', GuardNgin_Quiet::hook( array( __CLASS__, 'finish' ) ), PHP_INT_MAX );
	}

	/**
	 * The lines for one or both rules.
	 *
	 * @param array $rules php, webp.
	 * @param array $keep  Lines that are there now: an older way to write one of them stays.
	 * @param array $https Lines of the rule for https.
	 * @return array
	 */
	public static function lines( $rules, $keep = array(), $https = array() ) {
		$php  = in_array( 'php', $rules, true );
		$webp = in_array( 'webp', $rules, true );
		$older = array_flip( array_intersect_key( self::OLDER, array_flip( $keep ) ) );
		// lane 155
		$below = self::$below;
		if ( null === $below ) {
			$below = self::way( $keep );
			$below = $below || array_intersect( array( self::PHP[0], array_keys( self::OLDER )[0] ), $keep ) ? $below : 'require';
		}
		$below = $php ? $below : false;
		$lines = array_merge(
			$php ? array( '# No PHP file may open in uploads' ) : array(),
			array( '<IfModule mod_rewrite.c>', 'RewriteEngine On' ),
			$php ? self::PHP : array(),
			$https ? array( '# http leads to https here too, as in the .htaccess of the public folder' ) : array(),
			$https,
			$webp ? array( '# Send the WebP copy (picture.jpg.webp) when it exists and the browser can read it' ) : array(),
			$webp ? self::WEBP : array(),
			array( '</IfModule>' ),
			$below ? array( '# The same for folders with rules of their own' ) : array(),
			$below ? ( 'deny' === $below ? self::DENY : self::BELOW ) : array(),
			$webp ? array( '<IfModule mod_headers.c>', self::VARY, 'Header append Vary Accept', '</FilesMatch>' ) : array(),
			$webp ? self::TYPE : array(),
			$webp ? array( '</IfModule>', 'AddType image/webp .webp' ) : array()
		);
		if ( ! self::$renew && in_array( self::WEBP[2], $keep, true ) ) {
			// A block from before 1.3.1 that works stays as it is, also when the other rule comes or goes.
			$lines = array_values( array_diff( $lines, array_diff( self::TYPE, $keep ) ) );
		}
		foreach ( $lines as $n => $line ) {
			$lines[ $n ] = isset( $older[ $line ] ) ? $older[ $line ] : $line;
		}
		return $lines;
	}

	/**
	 * lane look156. Which lines for the folders below are there?
	 *
	 * @param array $lines Lines of our part.
	 * @return string require, deny, or empty = none.
	 */
	private static function way( $lines ) {
		return in_array( self::BELOW[0], $lines, true ) ? ( in_array( self::DENY[2], $lines, true ) ? 'deny' : 'require' ) : '';
	}

	/**
	 * Is the rule for PHP files the older one, which does not stop x.php/a?
	 *
	 * @return bool
	 */
	public static function is_older() {
		return in_array( array_keys( self::OLDER )[0], self::ours( self::read() ), true );
	}

	/**
	 * Can the rule for WebP copies get the lines for the type? See older_fails().
	 *
	 * @return bool False also when the newer lines did not work here in the last months, or nobody may write the file.
	 */
	public static function is_behind() {
		return self::lacks_types() && (int) self::state( 'newer' ) < time() - self::AGAIN && ! self::blocked();
	}

	/**
	 * lane 155. Is our rule for PHP files there without the lines for the folders below, and can it get them?
	 *
	 * @return bool False also when they did not work here in the last months, or nobody may write the file.
	 */
	public static function is_open_below() {
		$ours = self::ours( self::read() );
		return in_array( self::PHP[0], $ours, true ) && ! in_array( self::BELOW[0], $ours, true ) && self::may_below();
	}

	/**
	 * lane 155. Were the lines for the folders below not tried without success in the last months? Version 1.5.5 wrote that down under
	 * "below". It asked for a file that is not there, and LiteSpeed says nothing about the lines then. So that does not count.
	 *
	 * @return bool
	 */
	private static function may_below() {
		return (int) self::state( 'ways' ) < time() - self::AGAIN && ! self::blocked();
	}

	/**
	 * lane 155. Can our lines help in folders where the rule above does not count?
	 *
	 * @param array $open See open_folders().
	 * @return bool
	 */
	public static function wants_below( $open ) {
		return self::is_open_below() || ( $open && ! in_array( 'php', self::here(), true ) && self::may_below() ) || ( $open && ! self::blocked() && GuardNgin_Below::can_close( $open ) );
	}

	/**
	 * lane 155. Folders in uploads that have rules of their own, and where a PHP file is not refused. Asked on the website.
	 *
	 * @param array $own  Every .htaccess below uploads, see folders().
	 * @param bool  $all  Set to true when there was one, and each of them was asked.
	 * @return array Folders.
	 */
	public static function open_folders( $own, &$all = false ) {
		return GuardNgin_Below::open_folders( $own, $all );
	}

	/**
	 * lane look156. Ask the website for a file in uploads, for GuardNgin_Below.
	 *
	 * @param string $path Path in uploads.
	 * @param bool   $page Is there perhaps no such file? Then WordPress makes a whole page, and that can take long.
	 * @return array code and body.
	 */
	public static function file_answer( $path, $page = false ) {
		return self::ask( $path, 'image/png,image/jpeg', false, $page ? GuardNgin_Pace::MOST : 5 );
	}

	/**
	 * lane look156. Has this test so many seconds left? Outside of a test always.
	 *
	 * @param float $seconds Seconds.
	 * @return bool
	 */
	public static function has_time( $seconds ) {
		return ! self::$until || self::$until - self::now() > $seconds;
	}

	/**
	 * Did the older lines stay because the newer ones do not work here?
	 *
	 * @return bool
	 */
	public static function is_kept() {
		return self::lacks_types() && (int) self::state( 'newer' ) >= time() - self::AGAIN;
	}

	/**
	 * Is the rule for WebP copies there without the lines for the type?
	 *
	 * @return bool
	 */
	private static function lacks_types() {
		$text = self::read();
		return in_array( 'webp', self::here( $text ), true ) && array_diff( self::TYPE, self::ours( $text ) );
	}

	/**
	 * The file with the rules.
	 *
	 * @return string
	 */
	public static function file() {
		return wp_get_upload_dir()['basedir'] . '/.htaccess';
	}

	/**
	 * Its content.
	 *
	 * @return string|null Null when there is no file.
	 */
	private static function read() {
		if ( self::closed() ) {
			return '';
		}
		return is_file( self::file() ) ? (string) file_get_contents( self::file() ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * What stands between our markers.
	 *
	 * @param string|null $text Content.
	 * @return string
	 */
	private static function part( $text ) {
		return preg_match( '~^[ \t]*# BEGIN ' . self::MARK . '\b[^\n]*\n(.*?)^[ \t]*# END ' . self::MARK . '\b~ms', (string) $text, $m ) ? $m[1] : '';
	}

	/**
	 * The lines of the rule for https between our markers.
	 *
	 * @param string|null $text Content.
	 * @return array
	 */
	private static function https( $text ) {
		return preg_match( self::HTTPS, self::part( $text ), $m ) ? array_map( 'trim', explode( "\n", trim( $m[0] ) ) ) : array();
	}

	/**
	 * The rule lines between our markers, without the ones for https.
	 *
	 * @param string|null $text Content.
	 * @return array Without comments.
	 */
	private static function ours( $text ) {
		$part = (string) preg_replace( self::HTTPS, '', self::part( $text ), 1 );
		return array_values(
			array_filter(
				array_map( 'trim', explode( "\n", $part ) ),
				static function ( $line ) {
					return '' !== $line && '#' !== $line[0];
				}
			)
		);
	}

	/**
	 * Is there a file that PHP may not read? Then nobody knows what would be lost.
	 *
	 * @return bool
	 */
	private static function closed() {
		clearstatcache( true, self::file() );
		return is_file( self::file() ) && ( ! is_readable( self::file() ) || ! GuardNgin_Sight::can( 'file_get_contents' ) );
	}

	/**
	 * Which of our rules are in the file?
	 *
	 * @param string|null|false $text Content, false = read it.
	 * @return array php, https, webp.
	 */
	public static function here( $text = false ) {
		$text  = false === $text ? self::read() : $text;
		$lines = self::ours( $text );
		$lines = array_merge( $lines, array_intersect_key( self::OLDER, array_flip( $lines ) ) );
		return array_values( array_filter( array( in_array( self::PHP[0], $lines, true ) ? 'php' : '', self::https( $text ) ? 'https' : '', in_array( self::WEBP[2], $lines, true ) ? 'webp' : '' ) ) );
	}

	/**
	 * The content with exactly these rules between our markers. Every other byte stays, also CRLF and a last line
	 * without an end. Without a rule the markers go too, and the content is what it was before they came.
	 *
	 * @param string|null $text  Content.
	 * @param array       $rules php, https, webp. Alone https is not needed: then the one of the public folder works.
	 * @param string|null $from  Content with the lines for https, when $text has none.
	 * @return string|null Null when nothing is left.
	 */
	private static function with( $text, $rules, $from = null ) {
		$text  = (string) $text;
		$rules = array( 'https' ) === $rules ? array() : $rules;
		$https = array();
		if ( in_array( 'https', $rules, true ) ) {
			$https = self::https( $text );
			$https = $https ? $https : self::https( $from );
			if ( ! $https ) {
				guardngin_load_checks();
				$https = array_slice( GuardNgin_Https::lines(), 2, -1 );
			}
		}
		$old  = preg_match( '~^[ \t]*# BEGIN ' . self::MARK . '\b.*?^[ \t]*# END ' . self::MARK . '\b[^\r\n]*(\r?\n|\z)~ms', $text, $m, PREG_OFFSET_CAPTURE );
		$eol  = false !== strpos( $old ? $m[0][0] : $text, "\r\n" ) ? "\r\n" : "\n";
		$part = implode( $eol, array_merge( array( '# BEGIN ' . self::MARK ), self::lines( $rules, self::ours( $text ), $https ), array( '# END ' . self::MARK ) ) );
		if ( $old ) {
			$head = substr( $text, 0, $m[0][1] );
			$tail = substr( $text, $m[0][1] + strlen( $m[0][0] ) );
			if ( $rules ) {
				$text = $head . $part . $m[1][0] . $tail;
			} else {
				// Our part is the end of the file and has no line end: then the line end before it came with it.
				$text = ( '' === $m[1][0] ? preg_replace( '~\r?\n\z~', '', $head ) : $head ) . $tail;
			}
		} elseif ( $rules ) {
			$text .= '' === $text || "\n" === substr( $text, -1 ) ? $part . $eol : $eol . $part;
		}
		return '' === $text ? null : $text;
	}

	/**
	 * What stands in uploads/.htaccess besides our part.
	 *
	 * @return string
	 */
	public static function others() {
		return (string) self::with( self::read(), array() );
	}

	/**
	 * Is this a site of a network, but not its main site? The rules of the main site count here too.
	 *
	 * @return bool
	 */
	public static function is_part() {
		return is_multisite() && ! is_main_site();
	}

	/**
	 * Why can no rule be written here?
	 *
	 * @return string Reason, empty when it is possible.
	 */
	public static function blocked() {
		if ( self::is_part() ) {
			return 'In a network the main site takes care of it, for all sites.';
		}
		if ( self::closed() ) {
			return 'PHP may not read uploads/.htaccess.';
		}
		$text = (string) self::read();
		if ( is_link( self::file() ) ) {
			return 'uploads/.htaccess is a link to another file. GuardNgin leaves it alone.';
		}
		// With only one of the two markers nobody knows where our part ends.
		if ( preg_match_all( '~# (BEGIN|END) ' . self::MARK . '\b~', $text, $m ) && array( 'BEGIN', 'END' ) !== $m[1] ) {
			return 'The markers "BEGIN GuardNgin" and "END GuardNgin" in uploads/.htaccess are not one pair. GuardNgin leaves the file alone.';
		}
		if ( array_diff( self::ours( $text ), self::lines( array( 'php', 'webp' ) ), self::DENY, self::BELOW, array_keys( self::OLDER ) ) ) {
			return 'The part between "BEGIN GuardNgin" and "END GuardNgin" in uploads/.htaccess has lines of somebody else. GuardNgin leaves them alone.';
		}
		if ( ! is_writable( dirname( self::file() ) ) || ( is_file( self::file() ) && ! is_writable( self::file() ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return 'PHP may not write uploads/.htaccess.';
		}
		require_once __DIR__ . '/class-guardngin-htaccess.php';
		// Not callable: an update is taken back right now, and the file on the disk is one of 1.7.2, where this question is private.
		if ( class_exists( 'GuardNgin_Htaccess', false ) && is_callable( array( 'GuardNgin_Htaccess', 'is_able' ) ) && ! GuardNgin_Htaccess::is_able() ) {
			return 'The hosting company has switched off functions of PHP that a safe change of uploads/.htaccess needs.';
		}
		// PHP can write it, because others may. But a new file would belong to PHP, and its owner could not change it any more.
		$owner = is_file( self::file() ) && function_exists( 'posix_geteuid' ) ? GuardNgin_Sight::ask( 'fileowner', self::file() ) : false;
		return false === $owner || posix_geteuid() === $owner ? '' : 'uploads/.htaccess belongs to another user of the server. GuardNgin leaves it alone.';
	}

	/**
	 * Put exactly these rules between our markers.
	 *
	 * @param array $rules php, https, webp.
	 * @return bool
	 */
	private static function write( $rules ) {
		$was = self::read();
		return self::put( self::with( $was, $rules ), $was );
	}

	/**
	 * End of the name of the file beside it. Every process has its own. No function for it that a server can switch off.
	 *
	 * @param string|null $more What comes after it from now on: ".php" for a PHP file, which a server must run and never show as text.
	 * @return string
	 */
	public static function tail( $more = null ) {
		static $tail = '', $end = '';
		$tail = $tail ? $tail : '.' . bin2hex( random_bytes( 6 ) ) . '.gn-tmp';
		$end  = null === $more ? $end : $more;
		return $tail . $end;
	}

	/**
	 * Write the file, or delete it, and only over the content that is expected: see GuardNgin_Htaccess::put().
	 *
	 * @param string|null $text   Content.
	 * @param string|null $expect Content of now.
	 * @return bool Does the file have the new content now?
	 */
	private static function put( $text, $expect ) {
		// finish() comes with every request, also with the one of a visitor. The checks are not loaded then.
		require_once __DIR__ . '/class-guardngin-htaccess.php';
		if ( ! GuardNgin_Htaccess::put( self::file(), $text, $expect ) ) {
			return false;
		}
		self::remember( 'changed', (int) self::now() );
		return true;
	}

	/**
	 * The saved old content, asked from the database itself: another process may have changed it.
	 *
	 * @return array|null time, key, was, copy. After a failed try also tries and next.
	 */
	private static function kept() {
		global $wpdb;
		$keep = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s LIMIT 1", self::OPEN ) ) );
		return is_array( $keep ) ? $keep : null;
	}

	/**
	 * Is an earlier change still not finished? Tries to finish it first.
	 *
	 * @return bool
	 */
	public static function stuck() {
		$keep = self::kept();
		if ( ! $keep || GuardNgin_Site::readonly() ) {
			return (bool) $keep;
		}
		return ( isset( $keep['next'] ) || $keep['time'] < self::now() - self::WAIT ) ? ! self::back() : true;
	}

	/**
	 * Keep the old content in a safe place, before anything is written. A content that is kept there already is never
	 * replaced, except by the same process.
	 *
	 * @param string $copy Copy of a picture that is made for the test.
	 * @return bool
	 */
	private static function open( $copy = '' ) {
		$keep = self::kept();
		if ( $keep && $keep['key'] !== self::$mine && self::stuck() ) {
			return false;
		}
		self::$mine = wp_generate_password( 20, false );
		$text       = self::read();
		$keep       = array( 'time' => (int) self::now(), 'key' => self::$mine, 'was' => null === $text ? null : base64_encode( $text ), 'copy' => $copy ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- any bytes must survive the database.
		update_option( self::OPEN, $keep, true );
		static $hooked = false;
		if ( ! $hooked ) {
			$hooked = true;
			// Also when PHP stops with an error or after its last second.
			register_shutdown_function( array( __CLASS__, 'end' ) );
		}
		return self::kept() === $keep;
	}

	/**
	 * The test went well. Only when the old content is still kept by this process: else somebody has put it back.
	 *
	 * @return bool
	 */
	private static function done() {
		$keep = self::kept();
		if ( ! $keep || $keep['key'] !== self::$mine || $keep['time'] < self::now() - self::WAIT + 15 ) {
			return false;
		}
		delete_option( self::OPEN );
		return ! self::kept();
	}

	/**
	 * The test did not end well: put back what this process has kept.
	 */
	public static function end() {
		$keep = self::$mine ? self::kept() : null;
		if ( $keep && $keep['key'] === self::$mine ) {
			self::back();
		}
		self::$mine = '';
	}

	/**
	 * Put the old content back, and delete the copy for the test. The old content is only forgotten when the file reads
	 * as it must. Otherwise it stays, and is tried again later.
	 *
	 * @return bool
	 */
	public static function back() {
		$keep = self::kept();
		if ( ! $keep ) {
			return true;
		}
		if ( $keep['copy'] && is_file( $keep['copy'] ) ) {
			unlink( $keep['copy'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$was = null === $keep['was'] ? null : base64_decode( $keep['was'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$now = self::read();
		// Somebody else changed other lines in the meantime: then only our part goes back.
		// lane 155: with or without the lines for the folders below, as it was.
		$below       = self::$below;
		self::$below = self::way( self::ours( $was ) );
		$goal        = self::with( $was, array() ) === self::with( $now, array() ) ? $was : self::with( $now, self::here( $was ), $was );
		self::$below = $below;
		if ( ! self::closed() && ( $now === $goal || self::put( $goal, $now ) ) ) {
			delete_option( self::OPEN );
			return true;
		}
		$keep['tries'] = isset( $keep['tries'] ) ? $keep['tries'] + 1 : 1;
		$keep['next']  = (int) self::now() + array( 1, 10, 60, 600, 1440 )[ min( 4, $keep['tries'] - 1 ) ] * MINUTE_IN_SECONDS;
		update_option( self::OPEN, $keep, true );
		return false;
	}

	/**
	 * PHP was killed during a test: put the old content back in the next request. Asks only what WordPress has loaded
	 * anyway, does not disturb a test that is still running, and gives up after five tries. Then the checks go on with it.
	 */
	public static function finish() {
		$all = wp_load_alloptions();
		if ( ! empty( $all['guardngin_htaccess_open'] ) ) {
			// The same for the .htaccess of the public folder and of wp-includes.
			guardngin_load_checks();
			GuardNgin_Htaccess::finish();
		}
		if ( ! empty( $all['guardngin_https_open'] ) ) {
			guardngin_load_checks();
			GuardNgin_Https::finish();
		}
		if ( ! empty( $all['guardngin_leftovers_open'] ) ) {
			guardngin_load_checks();
			GuardNgin_Leftovers::finish();
		}
		$keep = empty( $all[ self::OPEN ] ) ? null : maybe_unserialize( $all[ self::OPEN ] );
		if ( ! is_array( $keep ) || ( isset( $keep['next'] ) ? $keep['next'] : $keep['time'] + self::WAIT ) > self::now() || ( isset( $keep['tries'] ) && $keep['tries'] >= 5 ) ) {
			return;
		}
		self::back();
	}

	/**
	 * What is known about a rule.
	 *
	 * @param string $key php, https, webp, sends, changed or newer.
	 * @return mixed Null when nothing.
	 */
	public static function state( $key ) { // lane look156: public, for GuardNgin_Below.
		$all = get_option( self::STATE );
		return is_array( $all ) && isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Remember something about a rule.
	 *
	 * @param string $key   php, webp, sends, changed or newer.
	 * @param mixed  $value Null = forget.
	 */
	public static function remember( $key, $value ) { // lane look156: public
		if ( GuardNgin_Site::readonly() ) {
			return;
		}
		$all         = (array) get_option( self::STATE, array() );
		$all[ $key ] = $value;
		update_option( self::STATE, array_filter( $all ), false );
	}

	/**
	 * Why is this rule not there, as far as GuardNgin knows?
	 *
	 * @param string $rule php or webp.
	 * @return string server = it did not work here, cdn = a cache in front may mix up the two, cache = it did mix them up,
	 *                undone = a person took it out, picture = nothing to test with, empty = not tried.
	 */
	public static function why_not( $rule ) {
		$s = self::state( $rule );
		return isset( $s['why'], $s['time'] ) && ( in_array( $s['why'], array( 'undone', 'cache' ), true ) || $s['time'] > time() - self::AGAIN ) ? $s['why'] : '';
	}

	/**
	 * lane 155: the last test of a rule said no, and the website gives an error without the rule too.
	 *
	 * @param string $rule php, https or webp.
	 */
	public static function forget( $rule ) {
		if ( 'php' === $rule ) {
			self::remember( 'ways', null );
			self::remember( 'notown', null );
		}
		if ( 'server' === self::why_not( $rule ) ) {
			self::remember( $rule, null );
			'webp' === $rule && self::set_sending( null );
		}
	}

	/**
	 * lane slow: with less time no address is asked that can be a whole page. Not the usual time of a page: what the server refuses, and a
	 * small file of PHP, come at once.
	 *
	 * @return float Seconds.
	 */
	private static function least() {
		return min( 1, max( 0.5, GuardNgin_Pace::usual() ) );
	}

	/**
	 * Ask the website for a file in uploads.
	 *
	 * @param string $path   Path in uploads.
	 * @param string $accept What the browser can show.
	 * @param bool   $plain  The address as visitors use it: then a cache in front may answer.
	 * @param float  $most   lane slow: seconds for it. For a file 5 are enough: the server sends it itself.
	 * @return array code and body.
	 */
	private static function ask( $path, $accept = 'image/png,image/jpeg', $plain = false, $most = 5 ) {
		$url = wp_get_upload_dir()['baseurl'] . '/' . str_replace( '%2F', '/', rawurlencode( $path ) );
		// Half of it, for one redirect. That one comes from the server, at once. lane slow: so a page gets the whole time.
		$time = self::$until ? min( $most, ( self::$until - self::now() ) / ( $most > 5 ? 1 : 2 ) ) : $most;
		if ( $time < ( $most > 5 ? self::least() : 0.5 ) ) {
			GuardNgin_Pace::$silent = true; // lane slow
			return array( 'code' => 0, 'body' => '', 'headers' => array(), 'error' => 'no time left', 'slow' => 0 );
		}
		// The number at the end: no cache may answer. One redirect at most, so one question takes at most twice the time.
		$r         = GuardNgin_Tools::get( $plain ? $url : add_query_arg( 'guardngin', wp_rand(), $url ), array( 'timeout' => $time, 'redirection' => 1, 'headers' => array( 'Accept' => $accept ) ) );
		self::$cdn = self::$cdn ? self::$cdn : self::cdn( $r['headers'] );
		return $r;
	}

	/**
	 * Does this answer come through a cache or CDN? Many of them keep one file per address and do not look at Vary.
	 *
	 * @param array $headers Headers, small letters.
	 * @return string Name of the header, or empty.
	 */
	public static function cdn( $headers ) {
		foreach ( array_keys( $headers ) as $name ) {
			if ( preg_match( '~^(cf-(cache-status|ray)$|cdn-|x-(served-by$|varnish|cdn|hcdn|bdcdn|qc-|sucuri|amz-cf-|akamai|edge-|fastly|azure-ref)|x-([a-z]+-)*cache)~', $name ) ) {
				return $name;
			}
		}
		$server = isset( $headers['server'] ) && is_string( $headers['server'] ) ? $headers['server'] : '';
		if ( preg_match( '~cloudflare|cloudfront|bunnycdn|akamai|sucuri|keycdn~i', $server, $m ) ) {
			return $m[0];
		}
		return isset( $headers['age'], $headers['via'] ) ? 'age' : '';
	}

	/**
	 * Does the website refuse PHP files in uploads? Asked with a name that does not exist: no PHP file is ever written.
	 * The address x.php/a opens x.php too, so both are asked.
	 *
	 * @param bool $half Set to true when only x.php/a gets through.
	 * @return bool|null Null when it cannot be said: no answer, or everything there is refused.
	 */
	public static function stops_php( &$half = false ) {
		$half = false;
		$name = 'guardngin-' . strtolower( wp_generate_password( 10, false ) );
		// lane slow: where nothing refuses it, WordPress makes a whole page that says: not found. That takes as long as every page here.
		// Only the first of these questions needs it, as long as the server follows the rule.
		$long = GuardNgin_Pace::MOST;
		foreach ( array( '.php', '.php/x' ) as $end ) {
			$code = self::ask( $name . $end, 'image/png,image/jpeg', false, $long )['code'];
			if ( 403 !== $code ) {
				$half = '.php' !== $end && $code && $code < 500;
				return $code && $code < 500 ? false : null;
			}
		}
		// lane slow: an image that is there comes from the server itself, at once. One from a CDN says nothing about the server.
		$file  = function_exists( 'is_link' ) && function_exists( 'filesize' ) ? current( self::pictures() ) : '';
		$r     = $file ? self::ask( self::path( $file ) ) : array( 'code' => 0 );
		$other = 200 === $r['code'] && '' === self::cdn( $r['headers'] ) ? 200 : self::ask( $name . '.txt', 'image/png,image/jpeg', false, $long )['code'];
		return $other && 403 !== $other ? true : null;
	}

	/**
	 * New pictures of the website that a test can use, small ones, newest upload first.
	 *
	 * @return array Paths.
	 */
	private static function pictures() {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_type = 'attachment' AND post_mime_type IN ( 'image/jpeg', 'image/png' ) ORDER BY ID DESC LIMIT 30" ) as $id ) {
			foreach ( GuardNgin_Pictures::files( (int) $id ) as $file ) {
				if ( is_file( $file ) && ! is_link( $file ) && ! GuardNgin_Pictures::is_protected( $file ) && filesize( $file ) && filesize( $file ) < MB_IN_BYTES ) {
					$out[] = $file;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Path in uploads.
	 *
	 * @param string $file Path on the server.
	 * @return string
	 */
	private static function path( $file ) {
		return ltrim( substr( wp_normalize_path( $file ), strlen( wp_normalize_path( wp_get_upload_dir()['basedir'] ) ) ), '/' );
	}

	/**
	 * What do browsers get for a picture that has a copy?
	 *
	 * @param string $file  Picture.
	 * @param bool   $plain The address as visitors use it. Then the new browser asks before and after the old one: a server or
	 *                      cache can remember one of the two for the address.
	 * @return array For a new and an old browser: copy, picture, half (the right one of the two with the wrong type), other
	 *               (another file), error or none (no answer).
	 */
	private static function sends( $file, $plain = false ) {
		$out  = array();
		$text = array( 'copy' => file_get_contents( $file . '.webp' ), 'picture' => file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		foreach ( array_slice( array( 'image/webp,*/*', 'image/png,image/jpeg', 'image/webp,*/*' ), 0, $plain ? 3 : 2 ) as $n => $accept ) {
			$r  = self::ask( self::path( $file ), $accept, $plain );
			$is = $r['code'] ? ( $r['code'] < 400 ? 'other' : 'error' ) : 'none';
			if ( 200 === $r['code'] && $text['copy'] === $r['body'] ) {
				// For an old browser the name does not matter: it cannot show this.
				$is = 1 === $n || self::is_webp( $r ) ? 'copy' : 'half';
			} elseif ( 200 === $r['code'] && $text['picture'] === $r['body'] ) {
				$is = self::is_webp( $r ) ? ( 1 === $n ? 'half' : 'other' ) : 'picture';
			}
			if ( 2 !== $n || 'copy' === $out[0] ) {
				$out[ $n % 2 ] = $is;
			}
		}
		return $out;
	}

	/**
	 * The complete test of the rule for WebP: a new, an old and again a new browser, and a picture without a copy.
	 *
	 * @param string $file Picture with a copy.
	 * @param string $one  Picture without a copy, or empty.
	 * @return bool|null|string True, false, null when it cannot be said, "wait" when the answers are not right, "mixed" when
	 *                          an old browser gets a copy.
	 */
	private static function complete( $file, $one ) {
		$good = array( 'copy', 'picture' );
		$now  = self::sends( $file );
		if ( $good === $now ) {
			// The same address for both, as visitors ask it. A cache that ignores Vary mixes them up here.
			$now = self::sends( $file, true );
		}
		if ( 'copy' === $now[1] ) {
			return 'mixed';
		}
		if ( in_array( 'none', $now, true ) ) {
			return null;
		}
		if ( $good !== $now ) {
			return in_array( 'error', $now, true ) ? false : 'wait';
		}
		// A picture without a copy stays what it is.
		$r = $one ? self::ask( self::path( $one ), 'image/webp,*/*' ) : null;
		return $r ? ( $r['code'] ? 200 === $r['code'] && ! self::is_webp( $r ) : null ) : true;
	}

	/**
	 * Is there a block from before 1.3.1 that does not pass the complete test? Only then the newer lines go in: what works
	 * is never touched.
	 *
	 * @param string $file Picture with a copy. Empty = look for one.
	 * @return bool
	 */
	public static function older_fails( $file = '' ) {
		if ( ! self::is_behind() || self::kept() || GuardNgin_Pictures::others() ) {
			return false;
		}
		$list = $file ? array( $file ) : array_values( array_filter( self::pictures(), array( __CLASS__, 'has_copy' ) ) );
		if ( ! $list ) {
			return false;
		}
		$was         = self::$until;
		self::$until = self::now() + self::SLOW;
		try {
			return in_array( self::complete( $list[0], self::single() ), array( false, 'wait' ), true );
		} finally {
			self::$until = $was;
		}
	}

	/**
	 * Does the website call this answer WebP?
	 *
	 * @param array $r Answer.
	 * @return bool
	 */
	private static function is_webp( $r ) {
		$type = isset( $r['headers']['content-type'] ) ? $r['headers']['content-type'] : '';
		return false !== strpos( is_array( $type ) ? end( $type ) : $type, 'webp' );
	}

	/**
	 * Write one more rule and keep it only when the test says yes.
	 *
	 * @param string   $rule php, https or webp.
	 * @param callable $test See patient().
	 * @param string   $copy Copy of a picture that was made for the test.
	 * @param bool     $new  See patient().
	 * @return bool|null Answer of the test.
	 */
	private static function add( $rule, $test, $copy = '', $new = true ) {
		$ok = null;
		if ( ! self::open( $copy ) ) {
			return $ok;
		}
		try {
			$ok = self::write( array_values( array_intersect( array( 'php', 'https', 'webp' ), array_merge( self::here(), array( $rule ) ) ) ) ) ? self::patient( $test, $new ) : null;
		} finally {
			// Not done = another request has put the old content back, or it took too long.
			if ( ! $ok || ! self::done() || ! in_array( $rule, self::here(), true ) ) {
				$ok = $ok ? null : $ok;
				self::end();
			}
			self::$mine = '';
		}
		$ok && self::remember( 'changed', null );
		$ok && self::remember( 'known', md5( implode( "\n", GuardNgin_Parents::lost() ) ) );
		return $ok;
	}

	/**
	 * Take one rule out of the file.
	 *
	 * @param string $rule php or webp.
	 * @return bool Is it out? The file is read again for that.
	 */
	private static function out( $rule ) {
		self::end();
		if ( ! self::blocked() && self::open() && ! ( self::write( array_values( array_diff( self::here(), array( $rule ) ) ) ) && self::done() ) ) {
			self::end();
		}
		self::$mine = '';
		return ! in_array( $rule, self::here(), true );
	}

	/**
	 * Rules above uploads that do not work there because of our part, and that nobody has accepted yet with a click.
	 *
	 * @return array
	 */
	public static function missed() {
		$lost = self::here() ? GuardNgin_Parents::lost() : array();
		$sum  = static function ( $lost ) {
			return md5( implode( "\n", $lost ) );
		};
		// Until 1.3.7 the list was longer. Who has accepted that one has accepted this one too.
		return $lost && ! in_array( self::state( 'known' ), array( $sum( $lost ), $sum( GuardNgin_Parents::lost( true ) ) ), true ) ? $lost : array();
	}

	/**
	 * Answer for the log of fixes. A rule that does not work goes out of the file, also when it stood there before.
	 * What the answer says about the file is read from the file.
	 *
	 * @param string    $rule php or webp.
	 * @param bool|null $ok   Works, does not work here, or not known.
	 * @param string    $say  Text when it works, or the reason why not.
	 * @param bool      $had  Was the rule in the file before?
	 * @return array
	 */
	private static function answer( $rule, $ok, $say, $had = false ) {
		if ( $ok ) {
			self::remember( $rule, null );
			return array( 'ok' => true, 'message' => $say, 'old' => array(), 'new' => array() );
		}
		if ( false === $ok ) {
			self::remember( $rule, array( 'why' => self::$why, 'time' => time() ) );
			$had && self::out( $rule );
		}
		if ( in_array( $rule, self::here(), true ) ) {
			$end = 'The rule is still in uploads/.htaccess.';
		} else {
			$end = $had ? 'The rule was taken out of uploads/.htaccess.' : 'uploads/.htaccess is as before.';
		}
		return array( 'ok' => false, 'unsure' => null === $ok, 'message' => ( $say ? $say : ( false === $ok ? 'This server does not follow the rule. The hosting company must set it.' : 'It could not be tested on the website.' ) ) . ' ' . $end );
	}

	/**
	 * Fix: no PHP file opens in uploads.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array
	 */
	public static function add_php( $auto = false ) {
		self::$auto = $auto;
		return self::timed( 'try_php' );
	}

	/**
	 * Look in so many folders of uploads at most.
	 *
	 * @var int
	 */
	public static $most = 5000;

	/**
	 * Folders in uploads that the rule for PHP files would close, with every picture in them: their name ends in .php.
	 *
	 * @param array $own lane 155: every .htaccess below uploads is added here.
	 * @return array|null Names in uploads. Null = nobody knows: more folders than $most, and none found until there, or PHP may not look.
	 */
	public static function folders( &$own = array() ) {
		$most = self::$most;
		$base = wp_normalize_path( wp_get_upload_dir()['basedir'] );
		$out  = array();
		$all  = array( '' );
		if ( ! GuardNgin_Sight::can( 'scandir', 'is_link' ) ) {
			return null; // Nobody can look for them.
		}
		while ( $all ) {
			$next = array();
			foreach ( $all as $dir ) {
				if ( --$most < 0 ) {
					return $out ? $out : null;
				}
				foreach ( (array) @scandir( $base . $dir ) as $name ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a folder can be closed for PHP.
					if ( '.htaccess' === $name && '' !== $dir && ! is_link( "$base$dir/$name" ) ) {
						$own[] = ltrim( "$dir/$name", '/' ); // lane 155
					}
					// A name with another ending is a file: that saves a question to the disk for every picture.
					if ( ! $name || '.' === $name[0] || ( preg_match( '~\.(jpe?g|png|gif|webp|avif|svg|pdf|mp4|zip)$~i', $name ) ) || is_link( "$base$dir/$name" ) || ! is_dir( "$base$dir/$name" ) ) {
						continue;
					}
					if ( preg_match( '~\.(php[0-9]?|phtml|phar)$~i', $name ) ) {
						$out[] = ltrim( "$dir/$name", '/' );
					} else {
						$next[] = "$dir/$name";
					}
				}
			}
			$all = $next;
		}
		return $out;
	}

	/**
	 * Run a fix with one limit for all its requests, and leave nothing half done.
	 *
	 * @param string $what try_php, try_https or try_webp.
	 * @return array
	 */
	private static function timed( $what ) {
		return GuardNgin_Lock::alone(
			static function () use ( $what ) {
				return self::timed_alone( $what );
			},
			GuardNgin_Lock::busy()
		);
	}

	/** See timed(). The caller has the lock of GuardNgin_Lock::alone(). */
	private static function timed_alone( $what ) {
		if ( self::stuck() ) {
			return array( 'ok' => false, 'message' => self::STUCK );
		}
		self::$cdn   = '';
		self::$why   = 'server';
		GuardNgin_Pace::rest(); // lane gentle: before its time begins.
		self::$until = self::now() + max( self::LEAST, min( self::LIMIT, GuardNgin_Job::left() ) );
		try {
			// Right after an undo the website still follows the old file.
			self::left() && self::pause( self::left() );
			return GuardNgin_Pace::together(
				static function () use ( $what ) {
					return self::$what();
				}
			);
		} finally {
			self::$until = 0;
			self::end();
			'try_php' === $what && GuardNgin_Below::clear(); // lane look156
		}
	}

	/**
	 * The result of sends() without the types: they are not the business of the rule for PHP.
	 *
	 * @param array $sends See sends().
	 * @return array
	 */
	private static function bodies( $sends ) {
		foreach ( array( 'copy', 'picture' ) as $n => $right ) {
			$sends[ $n ] = isset( $sends[ $n ] ) && 'half' === $sends[ $n ] ? $right : ( isset( $sends[ $n ] ) ? $sends[ $n ] : '' );
		}
		return $sends;
	}

	/** The work of add_php(). @return array */
	private static function try_php() {
		if ( self::$auto && 'undone' === self::why_not( 'php' ) ) {
			return array( 'ok' => false, 'message' => 'Somebody took this rule out. GuardNgin does not write it again by itself. Nothing was changed.' );
		}
		$no = self::blocked();
		if ( $no ) {
			return array( 'ok' => false, 'message' => $no );
		}
		$works = self::stops_php( $half );
		if ( $half && self::is_older() ) {
			return array( 'ok' => false, 'message' => 'The rule that is there was written by hand. GuardNgin does not change it.' );
		}
		// lane 155: the rule can work in uploads, and not in a folder below that has rules of its own.
		$had = in_array( 'php', self::here(), true );
		$own = array();
		$all = self::$auto || $works ? self::folders( $own ) : array();
		if ( $works && ! self::wants_below( self::open_folders( $own ) ) ) {
			return array( 'ok' => true, 'message' => 'This website refuses PHP files in uploads already. Nothing was changed.' );
		}
		$dirs = self::$auto ? $all : array();
		if ( array() !== $dirs ) {
			return array( 'ok' => false, 'message' => ( $dirs ? 'A folder in uploads has a name that ends in .php.' : 'Uploads has too many folders to look for one with a name that ends in .php.' ) . ' A person must decide. Nothing was changed.' );
		}
		if ( self::$auto && ! self::here() && GuardNgin_Parents::lost() ) {
			return array( 'ok' => false, 'message' => 'Rules in a folder above uploads would not work there any more. A person must decide. Nothing was changed.' );
		}
		$list = self::pictures();
		$file = $list ? $list[0] : '';
		$ask  = static function () use ( $file ) {
			return $file ? self::ask( self::path( $file ) )['code'] : 200;
		};
		$pair = array_values( array_filter( $list, array( __CLASS__, 'has_copy' ) ) );
		$was  = $pair ? self::sends( $pair[0] ) : array();
		if ( null === $works || 200 !== $ask() ) {
			return self::answer( 'php', null, '', $had );
		}
		// lane look156: the folders of an older rule that are still open. When the lines are there and do not reach one of them, it gets our own.
		$way = self::may_below() && ! ( $works && $had && self::way( self::ours( self::read() ) ) ) ? self::find_way( $works ) : false;
		if ( 'later' === $way ) {
			return GuardNgin_Pace::once_more();
		}
		if ( $works && ( false === $way || 'own' === $way ) ) {
			return self::close_own( $own );
		}
		$lines = in_array( $way, array( 'require', 'deny' ), true ) ? $way : false;
		if ( $works && ! $lines ) {
			return array( 'ok' => 'closed' === $way, 'unsure' => null === $way, 'message' => null === $way ? 'The lines for folders with rules of their own could not be tested on the website. uploads/.htaccess is as before.' : ( 'closed' === $way ? 'The server refuses PHP files also in folders with rules of their own. Nothing was changed.' : self::NO_WAY . ' uploads/.htaccess is as before.' ) );
		}
		$fails = false;
		$test  = static function () use ( $ask, $pair, $was, $works, &$fails ) {
			$fails   = false;
			$picture = $ask();
			if ( 200 !== $picture ) {
				$fails = (bool) $picture;
				return $picture ? false : null;
			}
			$ok = self::stops_php();
			if ( $ok && self::$below ) {
				$is = GuardNgin_Below::stops();
				if ( ! $is ) {
					$fails = false === $is;
					// With a rule that worked before, the answer can still be from the old file.
					return false === $is ? 'wait' : null;
				}
			}
			if ( $ok ) {
				// Asked once more: the answer before can be from the old file, and this one is not.
				$picture = $ask();
				if ( 200 !== $picture ) {
					$fails = (bool) $picture;
					return $picture ? false : null;
				}
			}
			if ( $ok && $pair && ! in_array( self::bodies( self::sends( $pair[0] ) ), array( self::bodies( $was ), array( 'copy', 'picture' ) ), true ) ) {
				$ok = false;
			}
			return false === $ok ? 'wait' : $ok;
		};
		$ok    = null;
		try {
			self::$below = $lines;
			$ok          = self::add( 'php', $test );
			if ( $lines && false === $ok && $fails && ! self::kept() ) { // Not while the file could not be put back.
				// It worked in the folder for the test, and not in uploads itself. The rule is good without these lines too.
				self::remember( 'ways', time() );
				if ( $works ) {
					return array( 'ok' => false, 'message' => self::NO_WAY . ' uploads/.htaccess is as before.' );
				}
				$lines       = false;
				self::$below = false;
				$ok          = self::add( 'php', $test );
			}
		} finally {
			self::$below = null;
		}
		$ok && $lines && self::remember( 'ways', null );
		$ok && self::remember( 'seen', null );
		if ( $works && ! $ok ) {
			return array( 'ok' => false, 'unsure' => null === $ok, 'message' => 'The lines for folders with rules of their own could not be tested on the website. ' . ( self::kept() ? 'uploads/.htaccess could not be put back yet.' : 'uploads/.htaccess is as before.' ) );
		}
		return self::answer( 'php', $ok, $ok ? 'PHP files in uploads are refused now' . ( $lines ? ', also in folders with rules of their own' : '' ) . ', and images still open. Tested on the website.' . ( $lines ? ' ' . GuardNgin_Below::SAYS[ $lines ] : '' ) : '', $had );
	}

	/** lane look156: no way for the folders below works here. */
	const NO_WAY = 'The lines for folders with rules of their own do not work here.';

	/**
	 * lane look156. Which way closes folders with rules of their own here? Its answer is kept for an hour, because the test of the real file
	 * can need a request of its own.
	 *
	 * @param bool $works Does the rule work in uploads itself? Then there is no other test after "none" and "closed".
	 * @return string|null See GuardNgin_Below::find(). "later" = this request has too little time for what comes next.
	 */
	private static function find_way( $works ) {
		$was  = self::state( 'way' );
		$kept = is_array( $was ) && $was[1] > time() - HOUR_IN_SECONDS;
		$way  = $kept ? $was[0] : GuardNgin_Below::find( $works );
		$was && self::remember( 'way', null ); // It counts one time. The next try looks again.
		$end = in_array( $way, array( 'none', 'closed' ), true );
		if ( $way && ! $kept && ! ( $works && $end ) && ! self::has_time( self::SLOW ) ) {
			self::remember( 'way', array( $way, time() ) );
			if ( self::state( 'way' ) ) {
				return 'later';
			}
		}
		if ( $end || 'own' === $way ) {
			self::remember( 'ways', time() ); // Nothing of it will stand in uploads/.htaccess, so nobody asks for it every night.
		}
		return $way;
	}

	/**
	 * lane look156. The rule works in uploads, and no line in uploads/.htaccess reaches the folders with rules of their own: each of them gets
	 * ours.
	 *
	 * @param array $own Every .htaccess below uploads.
	 * @return array ok, message.
	 */
	private static function close_own( $own ) {
		$open = GuardNgin_Below::open_folders( $own );
		$dirs = GuardNgin_Below::can_close( $open );
		if ( ! $dirs ) {
			return array( 'ok' => ! $open, 'message' => $open ? self::NO_WAY . ' Nothing was changed.' : 'No folder in uploads lets PHP files open now. Nothing was changed.' );
		}
		$good = GuardNgin_Below::close( $dirs );
		if ( ! $good ) {
			return array( 'ok' => false, 'unsure' => null === $good, 'message' => null === $good ? 'A line in the folders with rules of their own could not be tested on the website. Everything is as before.' : 'A line in the folders with rules of their own does not work here. Everything is as before.' );
		}
		return array( 'ok' => true, 'message' => 'PHP files are refused now in folders of uploads with rules of their own too: ' . GuardNgin_Tools::join( $good, 5 ) . '. Tested on the website. ' . GuardNgin_Below::SAYS['own'], 'old' => array(), 'new' => array() );
	}

	/**
	 * Does our part here hide the rule for https in the public folder from the server?
	 *
	 * @return bool
	 */
	public static function hides_https() {
		return self::here() && ! in_array( 'https', self::here(), true );
	}

	/**
	 * Fix: http leads to https in uploads too. Only next to the rule of GuardNgin in the public folder.
	 *
	 * @return array
	 */
	public static function add_https() {
		return self::timed( 'try_https' );
	}

	/**
	 * Take the rule for https out, because the one in the public folder goes too.
	 *
	 * @return bool Is it out?
	 */
	public static function leave_https() {
		return ! in_array( 'https', self::here(), true ) || ( ! self::stuck() && self::out( 'https' ) );
	}

	/** The work of add_https(). @return array */
	private static function try_https() {
		$no = GuardNgin_Https::has_rule() ? self::blocked() : 'GuardNgin has no rule for https in the public folder. Nothing was changed.';
		if ( $no ) {
			return array( 'ok' => false, 'message' => $no );
		}
		if ( ! self::hides_https() ) {
			return array( 'ok' => true, 'message' => 'http leads to https in uploads already. Nothing was changed.' );
		}
		$list = self::pictures();
		$pair = array_values( array_filter( $list, array( __CLASS__, 'has_copy' ) ) );
		$file = $pair ? $pair[0] : ( $list ? $list[0] : '' );
		$look = static function () use ( $pair, $file ) {
			return $pair ? self::bodies( self::sends( $file ) ) : ( $file ? array( self::ask( self::path( $file ) )['code'] ) : array() );
		};
		$was  = $look();
		if ( array_intersect( array( 'none', 'error', 0 ), $was ) ) {
			return self::answer( 'https', null, '' );
		}
		// A name that does not exist: many servers send a real file themselves and never come to the rule.
		$name = 'guardngin-' . strtolower( wp_generate_password( 10, false ) ) . '.txt';
		$ok   = self::add(
			'https',
			static function () use ( $name, $look, $was ) {
				$url  = set_url_scheme( wp_get_upload_dir()['baseurl'], 'https' ) . '/' . $name . '?a=1';
				$safe = self::where( $url );
				if ( null === $safe || '' !== $safe ) {
					return null === $safe ? null : false; // https leads away: a loop.
				}
				$to = self::where( set_url_scheme( $url, 'http' ) );
				if ( $url !== $to ) {
					return null === $to ? null : 'wait';
				}
				$now = $look();
				return $now === $was ? true : ( array_intersect( array( 'none', 0 ), $now ) ? null : false );
			}
		);
		return self::answer( 'https', $ok, $ok ? 'Images and other files in uploads lead from http to https now, as the rest of the website. Tested on the website.' : '' );
	}

	/**
	 * Where does an address lead, with a redirect that lasts?
	 *
	 * @param string $url Address.
	 * @return string|null Address, empty = nowhere, null = no answer.
	 */
	private static function where( $url ) {
		$time = min( GuardNgin_Pace::patience(), self::$until - self::now() ); // lane slow: there is no such file, so WordPress makes a whole page.
		$r    = $time < self::least() ? array( 'code' => 0 ) : GuardNgin_Tools::get( $url, array( 'timeout' => $time, 'redirection' => 0 ) );
		if ( ! $r['code'] ) {
			GuardNgin_Pace::$silent = true; // lane slow
			return null;
		}
		$to = isset( $r['headers']['location'] ) ? (array) $r['headers']['location'] : array();
		return $r['code'] >= 300 && $r['code'] < 400 && $to ? end( $to ) : '';
	}

	/**
	 * Do browsers get the WebP copies, as far as the last test knows?
	 *
	 * @return string yes, no, or empty when it was not tested.
	 */
	public static function sending() {
		return (string) self::state( 'sends' );
	}

	/**
	 * Note the result of a test of the copies.
	 *
	 * @param string|null $is yes, no, or null for not known.
	 */
	public static function set_sending( $is ) {
		self::remember( 'sends', $is );
	}

	/**
	 * Fix: browsers that can read WebP get the copies. Tested with one real picture. When the website has no copy yet,
	 * one is made for the test, and it goes again when the rule does not work.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array
	 */
	public static function add_webp( $auto = false ) {
		self::$auto = $auto;
		return self::timed( 'try_webp' );
	}

	/** The work of add_webp(). @return array */
	private static function try_webp() {
		if ( GuardNgin_Pictures::others() ) {
			return array( 'ok' => false, 'message' => 'GuardNgin makes no WebP copies here: another plugin works on the images.' );
		}
		list( $file, $copy ) = self::pair();
		if ( ! $file ) {
			self::remember( 'webp', array( 'why' => 'picture', 'time' => time() ) );
			return array( 'ok' => false, 'message' => 'There is no image yet that can be used for a test. Nothing was changed.' );
		}
		$ok   = null;
		$say  = '';
		$good = array( 'copy', 'picture' );
		$had  = in_array( 'webp', self::here(), true );
		$now  = self::sends( $file );
		$one  = self::single();
		$full = $good === $now ? self::complete( $file, $one ) : null;
		// Older lines that do their work, but not with the right types: the newer ones go in. When those do not work, these stay.
		$old = self::is_behind() && $good === self::bodies( $now ) && ( $good !== $now || in_array( $full, array( false, 'wait' ), true ) );
		if ( 'copy' === $now[1] || 'mixed' === $full ) {
			$ok        = false;
			self::$why = $had ? 'cache' : 'cdn';
			$say       = self::MIXED;
		} elseif ( $good === $now && null === $full && self::is_behind() ) {
			$say = ''; // No answer in the middle of the test: that is no reason to touch the older lines.
		} elseif ( $good === self::bodies( $now ) && true !== $full && self::is_kept() ) {
			self::set_sending( 'yes' );
			return array( 'ok' => false, 'message' => 'Browsers get the WebP copies. The newer lines for them did not work here, so the older ones stay. Nothing was changed.' );
		} elseif ( $good === $now && ! $old ) {
			// The copy for the test stays.
			$ok = ! $copy || self::done() ? true : null;
			if ( $ok ) {
				self::set_sending( 'yes' );
				return array( 'ok' => true, 'message' => 'Browsers get the WebP copies already. Nothing was changed.' );
			}
		} elseif ( in_array( 'none', $now, true ) ) {
			$say = '';
		} elseif ( array( 'picture', 'picture' ) !== $now && ! $old ) {
			$ok  = false;
			$say = 'The website does not send the images as they are on the server, so the rule cannot be tested.';
		} elseif ( self::$cdn && ! $old ) {
			$ok        = false;
			self::$why = 'cdn';
			$say       = 'There is a cache or CDN in front of the website (' . self::$cdn . '). It may give the WebP copy to browsers that cannot show it.';
		} elseif ( self::blocked() ) {
			$ok  = false;
			$say = self::blocked();
		} elseif ( self::$auto && ! self::here() && GuardNgin_Parents::lost() ) {
			self::set_sending( 'no' );
			return array( 'ok' => false, 'message' => 'Rules in a folder above uploads would not work there any more. A person must decide. Nothing was changed.' );
		} else {
			$php         = self::stops_php();
			self::$renew = self::is_behind();
			try {
				$ok = self::add(
					'webp',
					static function () use ( $file, $php, $one, &$say ) {
						$ok = self::complete( $file, $one );
						if ( 'mixed' === $ok ) {
							self::$why = 'cache';
							$say       = self::MIXED;
							return false;
						}
						// The new rule must not switch off a rule for PHP files that stands in a folder above.
						return true === $ok && $php ? self::stops_php() : $ok;
					},
					$copy,
					// The older lines can give good answers too, now and then.
					! $old
				);
			} finally {
				self::$renew = false;
			}
			if ( $old && ! $ok ) {
				false === $ok && self::remember( 'newer', time() );
				$back = array_diff( self::TYPE, self::ours( self::read() ) );
				return array( 'ok' => false, 'unsure' => null === $ok, 'message' => ( false === $ok ? 'The newer lines for WebP copies do not work here.' : 'The newer lines for WebP copies could not be tested on the website.' ) . ( $back ? ' The lines from before are back.' : ' uploads/.htaccess could not be put back yet.' ) );
			}
			if ( $old ) {
				self::set_sending( 'yes' );
				self::remember( 'newer', null );
				return array( 'ok' => true, 'message' => 'The rule for WebP copies has its newer lines now. Tested on the website with one image.' );
			}
		}
		self::set_sending( $ok ? 'yes' : ( false === $ok ? 'no' : null ) );
		return self::answer( 'webp', $ok, $ok ? 'Browsers that can read WebP get the smaller copies now. Tested on the website with one image.' : $say, $had );
	}

	/**
	 * A picture with a copy.
	 *
	 * @return array Picture, and its copy when it was made just now. Empty when there is none.
	 */
	private static function pair() {
		$list = self::pictures();
		foreach ( $list as $file ) {
			if ( self::has_copy( $file ) ) {
				return array( $file, '' );
			}
		}
		foreach ( GuardNgin_Pictures::engine() ? array_slice( $list, 0, 8 ) : array() as $file ) {
			if ( GuardNgin_Pictures::leave_out( $file ) || GuardNgin_Pictures::too_big( $file ) || file_exists( $file . '.webp' ) || ! self::open( $file . '.webp' ) ) {
				continue;
			}
			try {
				if ( GuardNgin_Pictures::webp( $file ) ) {
					return array( $file, $file . '.webp' );
				}
			} catch ( Throwable $e ) {
				continue; // A broken picture, or a full disk: the next one.
			}
		}
		return array( '', '' );
	}

	/**
	 * A picture without a copy.
	 *
	 * @return string Path, empty when there is none.
	 */
	private static function single() {
		foreach ( self::pictures() as $file ) {
			if ( ! file_exists( $file . '.webp' ) ) {
				return $file;
			}
		}
		return '';
	}

	/**
	 * Has this picture a WebP copy?
	 *
	 * @param string $file Path.
	 * @return bool
	 */
	public static function has_copy( $file ) {
		return is_file( $file . '.webp' ) && ! is_link( $file . '.webp' );
	}

	/**
	 * Until 1.3.0 GuardNgin asked once, at once. A server that needs some seconds for a new .htaccess was then one that does
	 * not follow it. Forget that once.
	 *
	 * @return bool Is there something to try again?
	 */
	public static function forget_server() {
		$again = (bool) self::state( 'below' ); // lane 155
		$again && self::remember( 'below', null );
		foreach ( array( 'php', 'webp' ) as $rule ) { // The one for https is younger.
			if ( 'server' === self::why_not( $rule ) ) {
				self::remember( $rule, null );
				'webp' === $rule && self::set_sending( null );
				$again = true;
			}
		}
		return $again;
	}

	/**
	 * Take one rule out again. The others stay.
	 *
	 * @param string $rule php, https or webp.
	 * @return array ok, message.
	 */
	public static function undo( $rule, $why = 'undone' ) {
		return GuardNgin_Lock::alone(
			static function () use ( $rule, $why ) {
				return self::undo_alone( $rule, $why );
			},
			'undone' === $why ? GuardNgin_Lock::busy_undo() : GuardNgin_Lock::busy()
		);
	}

	/** See undo(). The caller has the lock of GuardNgin_Lock::alone(). */
	private static function undo_alone( $rule, $why ) {
		// lane look156: the line in the files of the folders goes first.
		$own  = 'php' === $rule ? GuardNgin_Below::here() : array();
		$left = $own ? GuardNgin_Below::undo( $own ) : array();
		if ( $left ) {
			return array( 'ok' => false, 'message' => 'The line of GuardNgin could not be taken out of the .htaccess in ' . GuardNgin_Tools::join( $left, 5 ) . '.' );
		}
		$here = self::here();
		if ( $own && ! in_array( $rule, $here, true ) ) {
			self::remember( $rule, array( 'why' => $why, 'time' => time() ) );
			return array( 'ok' => true, 'message' => 'The line is out of the .htaccess of the folders.' );
		}
		$no = in_array( $rule, $here, true ) ? self::blocked() : 'The rule is not there any more. Nothing was changed.';
		$no = self::stuck() ? self::STUCK : $no;
		if ( ! $no && self::open() ) {
			if ( self::write( array_values( array_diff( $here, array( $rule ) ) ) ) && self::done() ) {
				self::$mine = '';
				self::remember( $rule, array( 'why' => $why, 'time' => time() ) );
				'webp' === $rule && self::set_sending( 'no' );
				return array( 'ok' => true, 'message' => 'The rule is out of uploads/.htaccess' . ( $own ? ', and out of the folders with rules of their own.' : '.' ) );
			}
			self::end();
		}
		return array( 'ok' => false, 'message' => $no ? $no : 'uploads/.htaccess could not be written. Nothing was changed.' );
	}
}
