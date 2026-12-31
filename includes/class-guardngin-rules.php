<?php
/**
 * Two rules in uploads/.htaccess: no PHP file opens there, and browsers get the WebP copy of a picture.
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

	/** Option: rule => why it is not there (server or undone) and when, and "sends" = yes or no for WebP copies. */
	const STATE = 'guardngin_rules';

	/** Option while a rule is being tested: time, old content, and a copy that was made for the test. */
	const OPEN = 'guardngin_rules_open';

	/** After this time a rule that did not work is tried again: the website may have moved. */
	const AGAIN = 90 * DAY_IN_SECONDS;

	/** The end also stops x.php/a, which opens x.php. */
	const PHP  = array( 'RewriteRule \.(php[0-9]?|phtml|phar)(/|$) - [F,L,NC]' );
	const WEBP = array(
		'RewriteCond %{HTTP_ACCEPT} image/webp',
		'RewriteCond %{REQUEST_FILENAME}.webp -f',
		'RewriteRule \.(png|jpe?g)$ %{REQUEST_URI}.webp [T=image/webp,E=GNWEBP:1,L,NC]',
	);

	const VARY = '<FilesMatch "(?i)\.(png|jpe?g|webp)$">';

	/** Lines that were written by hand before version 1.1.0, and the line they have now. They count, and nobody rewrites them. */
	const OLDER = array(
		'RewriteRule \.(php[0-9]?|phtml|phar)$ - [F,L,NC]' => self::PHP[0],
		'<FilesMatch "\.(png|jpe?g|webp)$">'               => self::VARY,
	);

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'finish' ), PHP_INT_MAX );
	}

	/**
	 * The lines for one or both rules.
	 *
	 * @param array $rules php, webp.
	 * @param array $keep  Lines that are there now: an older way to write one of them stays.
	 * @return array
	 */
	public static function lines( $rules, $keep = array() ) {
		$php  = in_array( 'php', $rules, true );
		$webp = in_array( 'webp', $rules, true );
		$older = array_flip( array_intersect_key( self::OLDER, array_flip( $keep ) ) );
		$lines = array_merge(
			$php ? array( '# No PHP file may open in uploads' ) : array(),
			array( '<IfModule mod_rewrite.c>', 'RewriteEngine On' ),
			$php ? self::PHP : array(),
			$webp ? array( '# Send the WebP copy (picture.jpg.webp) when it exists and the browser can read it' ) : array(),
			$webp ? self::WEBP : array(),
			array( '</IfModule>' ),
			$webp ? array( '<IfModule mod_headers.c>', self::VARY, 'Header append Vary Accept', '</FilesMatch>', '</IfModule>', 'AddType image/webp .webp' ) : array()
		);
		foreach ( $lines as $n => $line ) {
			$lines[ $n ] = isset( $older[ $line ] ) ? $older[ $line ] : $line;
		}
		return $lines;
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
		clearstatcache( true, self::file() );
		return is_file( self::file() ) ? (string) file_get_contents( self::file() ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * The rule lines between our markers, without comments.
	 *
	 * @param string|null $text Content.
	 * @return array
	 */
	private static function ours( $text ) {
		$part = preg_match( '~^[ \t]*# BEGIN ' . self::MARK . '\b[^\n]*\n(.*?)^[ \t]*# END ' . self::MARK . '\b~ms', (string) $text, $m ) ? $m[1] : '';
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
	 * Which of our rules are in the file?
	 *
	 * @param string|null|false $text Content, false = read it.
	 * @return array php, webp.
	 */
	public static function here( $text = false ) {
		$lines = self::ours( false === $text ? self::read() : $text );
		$lines = array_merge( $lines, array_intersect_key( self::OLDER, array_flip( $lines ) ) );
		return array_values( array_filter( array( in_array( self::PHP[0], $lines, true ) ? 'php' : '', in_array( self::WEBP[2], $lines, true ) ? 'webp' : '' ) ) );
	}

	/**
	 * Content without our part.
	 *
	 * @param string|null $text Content.
	 * @return string
	 */
	private static function rest( $text ) {
		$rest = preg_replace( '~^[ \t]*# BEGIN ' . self::MARK . '\b.*?^[ \t]*# END ' . self::MARK . '\b[^\n]*(\n|\z)~ms', '', (string) $text );
		return null === $rest ? (string) $text : $rest;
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
		$text = (string) self::read();
		// With only one of the two markers WordPress would delete everything after it.
		if ( preg_match_all( '~# (BEGIN|END) ' . self::MARK . '\b~', $text, $m ) && array( 'BEGIN', 'END' ) !== $m[1] ) {
			return 'The markers "BEGIN GuardNgin" and "END GuardNgin" in uploads/.htaccess are not one pair. GuardNgin leaves the file alone.';
		}
		if ( array_diff( self::ours( $text ), self::lines( array( 'php', 'webp' ) ), array_keys( self::OLDER ) ) ) {
			return 'The part between "BEGIN GuardNgin" and "END GuardNgin" in uploads/.htaccess has lines of somebody else. GuardNgin leaves them alone.';
		}
		return is_writable( is_file( self::file() ) ? self::file() : dirname( self::file() ) ) ? '' : 'PHP may not write uploads/.htaccess.'; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Put exactly these rules between our markers. All other lines stay. Without a rule the markers go too.
	 *
	 * @param array $rules php, webp.
	 * @return bool
	 */
	private static function write( $rules ) {
		$text = self::read();
		if ( $rules ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
			insert_with_markers( self::file(), self::MARK, self::lines( $rules, self::ours( $text ) ) );
		} elseif ( null !== $text ) {
			self::put( '' === trim( self::rest( $text ) ) ? null : self::rest( $text ) );
		}
		$now = self::read();
		return self::here( $now ) === $rules && self::same_rest( $text, $now );
	}

	/**
	 * Write the file, or delete it.
	 *
	 * @param string|null $text Content.
	 */
	private static function put( $text ) {
		if ( null !== $text ) {
			file_put_contents( self::file(), $text, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		} elseif ( is_file( self::file() ) ) {
			unlink( self::file() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * Do two contents differ only in our part?
	 *
	 * @param string|null $a Content.
	 * @param string|null $b Content.
	 * @return bool
	 */
	private static function same_rest( $a, $b ) {
		$clean = static function ( $text ) {
			return trim( str_replace( "\r", '', self::rest( $text ) ) );
		};
		return $clean( $a ) === $clean( $b );
	}

	/**
	 * Keep the old content in a safe place, before anything is written.
	 *
	 * @param string $copy Copy of a picture that is made for the test.
	 * @return bool
	 */
	private static function open( $copy = '' ) {
		$text = self::read();
		$keep = array( 'time' => time(), 'was' => null === $text ? null : base64_encode( $text ), 'copy' => $copy ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- any bytes must survive the database.
		update_option( self::OPEN, $keep, true );
		static $hooked = false;
		if ( ! $hooked ) {
			$hooked = true;
			// Also when PHP stops with an error or after its last second.
			register_shutdown_function( array( __CLASS__, 'back' ) );
		}
		return get_option( self::OPEN ) === $keep;
	}

	/**
	 * The test did not end well: the old content comes back, and a copy for the test goes.
	 */
	public static function back() {
		$keep = get_option( self::OPEN );
		if ( ! is_array( $keep ) ) {
			return;
		}
		$was = null === $keep['was'] ? null : base64_decode( $keep['was'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$now = self::read();
		if ( $now !== $was ) {
			// Somebody else changed other lines in the meantime: then only our part goes back.
			self::same_rest( $was, $now ) ? self::put( $was ) : self::write( self::here( $was ) );
		}
		if ( $keep['copy'] && is_file( $keep['copy'] ) ) {
			unlink( $keep['copy'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		delete_option( self::OPEN );
	}

	/**
	 * PHP was killed during a test: put the old content back in the next request. Asks only what WordPress has loaded
	 * anyway, and does not disturb a test that is still running.
	 */
	public static function finish() {
		$all  = wp_load_alloptions();
		$keep = empty( $all[ self::OPEN ] ) ? null : maybe_unserialize( $all[ self::OPEN ] );
		if ( is_array( $keep ) && $keep['time'] < time() - MINUTE_IN_SECONDS ) {
			self::back();
		}
	}

	/**
	 * What is known about a rule.
	 *
	 * @param string $key php, webp or sends.
	 * @return mixed Null when nothing.
	 */
	private static function state( $key ) {
		$all = get_option( self::STATE );
		return is_array( $all ) && isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Remember something about a rule.
	 *
	 * @param string $key   php, webp or sends.
	 * @param mixed  $value Null = forget.
	 */
	private static function remember( $key, $value ) {
		if ( GuardNgin_Runner::readonly() ) {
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
	 * @return string server = it did not work here, undone = a person took it out, picture = nothing to test with, empty = not tried.
	 */
	public static function why_not( $rule ) {
		$s = self::state( $rule );
		return isset( $s['why'], $s['time'] ) && ( 'undone' === $s['why'] || $s['time'] > time() - self::AGAIN ) ? $s['why'] : '';
	}

	/**
	 * Ask the website for a file in uploads.
	 *
	 * @param string $path   Path in uploads.
	 * @param string $accept What the browser can show.
	 * @return array code and body.
	 */
	private static function ask( $path, $accept = 'image/png,image/jpeg' ) {
		$url = wp_get_upload_dir()['baseurl'] . '/' . str_replace( '%2F', '/', rawurlencode( $path ) );
		// The number at the end: no cache may answer.
		return GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), $url ), array( 'timeout' => 5, 'headers' => array( 'Accept' => $accept ) ) );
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
		foreach ( array( '.php', '.php/x' ) as $end ) {
			$code = self::ask( $name . $end )['code'];
			if ( 403 !== $code ) {
				$half = '.php' !== $end && $code && $code < 500;
				return $code && $code < 500 ? false : null;
			}
		}
		$other = self::ask( $name . '.txt' )['code'];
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
	 * @param string $file Picture.
	 * @return array For a new and an old browser: copy, picture, other (another file or an error) or none (no answer).
	 */
	private static function sends( $file ) {
		$out = array();
		foreach ( array( 'image/webp,*/*', 'image/png,image/jpeg' ) as $accept ) {
			$r    = self::ask( self::path( $file ), $accept );
			$type = isset( $r['headers']['content-type'] ) ? $r['headers']['content-type'] : '';
			$webp = false !== strpos( is_array( $type ) ? end( $type ) : $type, 'webp' );
			$is   = $r['code'] ? 'other' : 'none';
			if ( 200 === $r['code'] && $webp && file_get_contents( $file . '.webp' ) === $r['body'] ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$is = 'copy';
			} elseif ( 200 === $r['code'] && ! $webp && file_get_contents( $file ) === $r['body'] ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$is = 'picture';
			}
			$out[] = $is;
		}
		return $out;
	}

	/**
	 * Write one more rule and keep it only when the test says yes.
	 *
	 * @param string   $rule php or webp.
	 * @param callable $test Gives true when the rule works, false when not, null when it cannot be said.
	 * @param string   $copy Copy of a picture that was made for the test.
	 * @return bool|null Answer of the test.
	 */
	private static function add( $rule, $test, $copy = '' ) {
		$ok = null;
		if ( ! self::open( $copy ) ) {
			return $ok;
		}
		try {
			$ok = self::write( array_values( array_intersect( array( 'php', 'webp' ), array_merge( self::here(), array( $rule ) ) ) ) ) ? $test() : null;
		} finally {
			if ( $ok ) {
				delete_option( self::OPEN );
			} else {
				self::back();
			}
		}
		self::remember( $rule, false === $ok ? array( 'why' => 'server', 'time' => time() ) : null );
		return $ok;
	}

	/**
	 * Answer for the log of fixes.
	 *
	 * @param bool|null $ok   Works, does not work here, or not known.
	 * @param string    $good Text when it works.
	 * @return array
	 */
	private static function answer( $ok, $good ) {
		if ( $ok ) {
			return array( 'ok' => true, 'message' => $good, 'old' => array(), 'new' => array() );
		}
		return array( 'ok' => false, 'message' => false === $ok ? 'This server does not follow the rule, so it was taken out again. The hosting company must set it.' : 'It could not be tested on the website, so nothing was changed.' );
	}

	/**
	 * Fix: no PHP file opens in uploads.
	 *
	 * @return array
	 */
	public static function add_php() {
		$no = self::blocked();
		if ( $no ) {
			return array( 'ok' => false, 'message' => $no );
		}
		$works = self::stops_php( $half );
		if ( $half && self::is_older() ) {
			return array( 'ok' => false, 'message' => 'The rule that is there was written by hand. GuardNgin does not change it.' );
		}
		if ( $works ) {
			return array( 'ok' => true, 'message' => 'This website refuses PHP files in uploads already. Nothing was changed.' );
		}
		$list = self::pictures();
		$file = $list ? $list[0] : '';
		$ask  = static function () use ( $file ) {
			return $file ? self::ask( self::path( $file ) )['code'] : 200;
		};
		$pair = array_values( array_filter( $list, array( __CLASS__, 'has_copy' ) ) );
		$was  = $pair ? self::sends( $pair[0] ) : array();
		if ( null === $works || 200 !== $ask() ) {
			return self::answer( null, '' );
		}
		$ok = self::add(
			'php',
			static function () use ( $ask, $pair, $was ) {
				$picture = $ask();
				if ( ! $picture ) {
					return null;
				}
				return 200 === $picture && ( ! $pair || self::sends( $pair[0] ) === $was ) ? self::stops_php() : false;
			}
		);
		return self::answer( $ok, 'PHP files in uploads are refused now, and pictures still open. Tested on the website.' );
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
	 * @return array
	 */
	public static function add_webp() {
		if ( ! GuardNgin_Settings::get( 'webp' ) || GuardNgin_Pictures::others() ) {
			return array( 'ok' => false, 'message' => 'GuardNgin makes no WebP copies here: the setting is off, or another plugin works on the pictures.' );
		}
		list( $file, $copy ) = self::pair();
		if ( ! $file ) {
			self::remember( 'webp', array( 'why' => 'picture', 'time' => time() ) );
			return array( 'ok' => false, 'message' => 'There is no picture yet that can be used for a test. Nothing was changed.' );
		}
		$ok   = null;
		$say  = '';
		$good = array( 'copy', 'picture' );
		try {
			$now = self::sends( $file );
			if ( $good === $now ) {
				$ok  = true;
				$say = 'Browsers get the WebP copies already. Nothing was changed.';
				delete_option( self::OPEN );
			} elseif ( in_array( 'none', $now, true ) ) {
				$say = '';
			} elseif ( array( 'picture', 'picture' ) !== $now ) {
				$ok  = false;
				$say = 'The website does not send the pictures as they are on the server, so the rule cannot be tested. Nothing was changed.';
			} elseif ( self::blocked() ) {
				$ok  = false;
				$say = self::blocked();
			} else {
				$php = self::stops_php();
				$ok  = self::add(
					'webp',
					static function () use ( $file, $good, $php ) {
						$now = self::sends( $file );
						if ( in_array( 'none', $now, true ) ) {
							return null;
						}
						// The new rule must not switch off a rule for PHP files that stands in a folder above.
						return $good === $now ? ( $php ? self::stops_php() : true ) : false;
					},
					$copy
				);
			}
		} finally {
			self::back();
		}
		if ( false === $ok ) {
			self::remember( 'webp', array( 'why' => 'server', 'time' => time() ) );
		}
		self::set_sending( $ok ? 'yes' : ( false === $ok ? 'no' : null ) );
		return $say ? array( 'ok' => (bool) $ok, 'message' => $say ) : self::answer( $ok, 'Browsers that can read WebP get the smaller copies now. Tested on the website with one picture.' );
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
		self::back();
		return array( '', '' );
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
	 * Take one rule out again. The other one stays.
	 *
	 * @param string $rule php or webp.
	 * @return array ok, message.
	 */
	public static function undo( $rule ) {
		$here = self::here();
		$no   = in_array( $rule, $here, true ) ? self::blocked() : 'The rule is not there any more. Nothing was changed.';
		if ( ! $no && self::open() ) {
			if ( self::write( array_values( array_diff( $here, array( $rule ) ) ) ) ) {
				delete_option( self::OPEN );
				self::remember( $rule, array( 'why' => 'undone', 'time' => time() ) );
				'webp' === $rule && self::set_sending( 'no' );
				return array( 'ok' => true, 'message' => 'The rule is out of uploads/.htaccess.' );
			}
			self::back();
		}
		return array( 'ok' => false, 'message' => $no ? $no : 'uploads/.htaccess could not be written. Nothing was changed.' );
	}
}
