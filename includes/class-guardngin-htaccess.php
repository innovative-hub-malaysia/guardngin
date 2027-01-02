<?php
/**
 * Changes a .htaccess outside uploads without ever leaving one behind that the server does not accept: such a file answers
 * 500 for everything below it, and in the public folder WordPress could not repair it any more.
 *
 * So the new lines are tried in a folder of their own in uploads first. Then the old content is kept in an option and in a
 * file, the new one takes its place in one step, and the website is tested. Anything but a clear yes puts the old one back.
 * On a slow website all this needs several requests: see GuardNgin_Steps.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

// uninstall.php loads this class without the others.
require_once __DIR__ . '/class-guardngin-sight.php';
require_once __DIR__ . '/class-guardngin-logs.php'; // lane log
require_once __DIR__ . '/class-guardngin-ini-rule.php';

/**
 * Class GuardNgin_Htaccess
 */
class GuardNgin_Htaccess {

	/** Option while a change is not proven yet: file, old content, sum of the new one. Loaded with every page. */
	const OPEN = 'guardngin_htaccess_open';

	/** End of the name of the old content beside the file. Servers give out no file whose name starts with .ht. */
	const BESIDE = '.guardngin';

	/** Start of the name of the folder in uploads where new lines are tried. */
	const TRY_DIR = 'guardngin-try-';

	/** Option: what a trial showed. Sum of the lines => array( time, does the server follow them? ). */
	const TRIED = 'guardngin_htaccess_tried';

	/**
	 * Seconds: everything in one request, one question, a trial, how late a server follows a new file, what a change needs at
	 * least in one request, and after how long another request puts it back. Some hosts stop PHP after 30.
	 */
	const LIMIT = 18;
	const ASK   = 12;
	const TRIAL = 10;
	const SLOW  = 12;
	const LEAST = 9;
	const WAIT  = 60;

	/** Why a change does not begin. See GuardNgin_Steps::is_seldom(). */
	const SELDOM = 'The website is slow, so its test needs several requests, and the timer of WordPress comes too seldom for that. Nothing was changed.';

	/** A larger file is not the usual one: a person looks first. */
	const MAX = 200 * KB_IN_BYTES;

	/** Key of the change that this process makes. @var string */
	private static $mine = '';

	/** What this process wrote: file, was (content before), text. Empty = nothing. @var array */
	private static $wrote = array();

	/** End of the change that is running. 0 = none. @var float */
	private static $until = 0;

	/** Folder of a trial that is running. @var string */
	private static $dir = '';

	/** The file as it was before the change, still open: another program can have opened it too, and write into it. @var array */
	private static $old = array();

	// ---------------------------------------------------------------- Time.

	/**
	 * The time. The tests have their own clock.
	 *
	 * @return float
	 */
	public static function now() {
		return GuardNgin_Rules::$clock ? call_user_func( GuardNgin_Rules::$clock[0] ) : microtime( true );
	}

	/**
	 * Wait.
	 *
	 * @param float $seconds Seconds.
	 */
	private static function pause( $seconds ) {
		GuardNgin_Steps::step(
			'pause',
			static function () use ( $seconds ) {
				GuardNgin_Rules::$clock ? call_user_func( GuardNgin_Rules::$clock[1], $seconds ) : usleep( (int) ( 1000000 * $seconds ) );
			}
		);
	}

	/**
	 * Do a change with a limit for all its questions together. PHP goes on when the browser does not wait any more.
	 *
	 * @param callable $do    Work.
	 * @param float    $limit Seconds.
	 * @return mixed What it gives back.
	 */
	public static function timed( $do, $limit = self::LIMIT ) {
		if ( self::$until ) {
			return $do(); // A part of a work that has its limit already.
		}
		static $ready = false;
		if ( ! $ready ) {
			$ready = true;
			// Also when PHP stops with an error or after its last second.
			register_shutdown_function( array( __CLASS__, 'end' ) );
			register_shutdown_function( array( 'GuardNgin_Https', 'end' ) );
		}
		$ignore      = ignore_user_abort( true );
		self::$until = self::now() + $limit;
		try {
			return $do();
		} finally {
			self::end();
			self::$until = 0;
			ignore_user_abort( (bool) $ignore );
		}
	}

	/**
	 * Seconds left for the work that is running.
	 *
	 * @return float
	 */
	public static function left() {
		return self::$until - self::now();
	}

	/**
	 * Seconds that one question may take.
	 *
	 * @param float $want Seconds.
	 * @return float Never more than what is left for the work that is running.
	 */
	public static function cap( $want ) {
		return self::$until ? min( $want, max( 0, self::left() ) ) : $want;
	}

	/**
	 * Do a change in as many requests as it needs. Each one has the limit.
	 *
	 * @param string   $fix Fix.
	 * @param callable $do  Work, made of steps.
	 * @return array ok, message. With half: it goes on in the next request.
	 */
	public static function work( $fix, $do ) {
		return self::timed(
			static function () use ( $fix, $do ) {
				return GuardNgin_Steps::run( $fix, $do );
			},
			self::share()
		);
	}

	/**
	 * Seconds for one request of a work. On a slow website WordPress needs some of them before it starts.
	 *
	 * @return float Enough for the longest step at least.
	 */
	private static function share() {
		$from = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : 0;
		return $from ? max( GuardNgin_Pace::need() + 3.5, min( self::LIMIT, self::LIMIT - ( self::now() - $from ) ) ) : self::LIMIT;
	}

	/**
	 * The time of this request is over: the change stays without a proof until the next one, which goes on with the test.
	 *
	 * @return bool False = somebody wrote into the old file in the meantime. Then the change went back.
	 */
	public static function hold() {
		if ( self::$mine && null !== self::lost( self::stuck_file() ) ) {
			self::end();
			return false;
		}
		self::$dir   = '';
		self::$mine  = '';
		self::$wrote = array();
		self::shut();
		return true;
	}

	/**
	 * A work ended before its proof: put its change back.
	 *
	 * @param string $key Key of its note.
	 */
	public static function drop( $key ) {
		$keep = self::kept();
		$keep && $keep['key'] === $key && self::back();
	}

	/** Whatever is not finished goes back. Only what this process wrote itself. */
	public static function end() {
		self::sweep( self::$dir );
		self::$dir = '';
		if ( self::$mine ) {
			$keep = self::kept();
			if ( $keep && $keep['key'] === self::$mine ) {
				self::$wrote ? self::back() : self::forget( $keep );
			} elseif ( self::$wrote ) {
				// Another process has the note now, and it holds what that one knows. This one takes its own lines out.
				$now  = self::read( self::$wrote['file'] );
				$goal = self::before( self::$wrote, $now );
				$now === $goal || false === $goal || self::put( self::$wrote['file'], $goal, $now );
			}
		}
		self::$mine  = '';
		self::$wrote = array();
		self::shut();
	}

	// ---------------------------------------------------------------- Questions to the website.

	/**
	 * Ask the website for an address, past every cache.
	 *
	 * @param string $url   Address.
	 * @param int    $hops  Redirects on this website that may be followed.
	 * @param bool   $as_is Ask for exactly this address, as a visitor does.
	 * @return array See GuardNgin_Tools::get().
	 */
	public static function ask( $url, $hops = 0, $as_is = false ) {
		$time = min( GuardNgin_Pace::patience(), self::$until ? self::left() / ( 1 + $hops ) : PHP_INT_MAX ); // lane slow
		if ( $time < 0.5 ) {
			GuardNgin_Pace::$silent = true; // lane slow
			return array( 'code' => 0, 'body' => '', 'headers' => array(), 'error' => 'no time left', 'slow' => 0 );
		}
		return GuardNgin_Tools::get( $as_is ? $url : add_query_arg( 'guardngin', wp_rand(), $url ), array( 'timeout' => $time, 'redirection' => $hops, 'sslverify' => true ) );
	}

	/**
	 * Ask for a page as a step of a work. One without an answer is not asked again in this round, because its page can still be at work.
	 *
	 * @param string        $url   Address.
	 * @param callable|null $say   Gets the answer, gives what is needed from it. The page itself is not kept.
	 * @param int           $hops  Redirects on this website that are followed.
	 * @param bool          $as_is See ask().
	 * @return array code, headers (those that somebody looks at), error, slow, say.
	 */
	public static function page( $url, $say = null, $hops = 0, $as_is = false ) {
		while ( true ) {
			$r = GuardNgin_Steps::step(
				'ask',
				static function () use ( $url, $say, $as_is ) {
					$r = self::ask( $url, 0, $as_is );
					if ( $r['code'] || $r['slow'] ) {
						GuardNgin_Steps::took( GuardNgin_Pace::$took ); // lane gentle: without the rest before it.
					}
					return array(
						'code'    => $r['code'],
						'headers' => array_intersect_key( $r['headers'], array_flip( array( 'location', 'content-type', 'x-powered-by', 'strict-transport-security', 'x-redirect-by', 'x-guardngin-try', 'x-guardngin-keep' ) ) ),
						'error'   => $r['error'],
						'slow'    => $r['slow'],
						'say'     => $say ? $say( $r ) : null,
					);
				},
				GuardNgin_Pace::need() + 1 + GuardNgin_Steps::rest() // lane slow
			);
			$to = $r['code'] >= 300 && $r['code'] < 400 ? self::header( $r, 'location' ) : array();
			$to = $to ? WP_Http::make_absolute_url( end( $to ), $url ) : '';
			if ( ! $to || $hops-- < 1 || ! GuardNgin_Tools::same_site( $to ) ) {
				return $r;
			}
			$url = $to;
		}
	}

	/**
	 * The values of one header. A server can send it more than once.
	 *
	 * @param array  $r    Answer.
	 * @param string $name Name in small letters.
	 * @return array Texts.
	 */
	public static function header( $r, $name ) {
		return isset( $r['headers'][ $name ] ) ? array_values( array_map( 'strval', (array) $r['headers'][ $name ] ) ) : array();
	}

	/**
	 * The home page, another page and the login, to compare before and after.
	 *
	 * @param array|null    $was  What it was before: then it stops at the first page that is worse.
	 * @param callable|null $good Gets the home page: has it what the new file gives? Without that the server still follows
	 *                            the old file, and then the other pages say nothing.
	 * @param callable|null $more Gets the home page with its text, gives what else is needed from it: home => more.
	 * @return array|bool|string|null Before: home, title, pages (address => code), null when there is nothing to compare with.
	 *                         After: true = as good as before, false = a page has an error now, "wait" = the server does not
	 *                         follow yet, null = it cannot be said.
	 */
	public static function look( $was = null, $good = null, $more = null ) {
		$home  = self::page(
			home_url( '/' ),
			static function ( $r ) use ( $more ) {
				return array( self::title( $r ), $more ? $more( $r ) : null );
			},
			1
		);
		$title = $home['say'][0];
		if ( $was && ( 200 !== $home['code'] || $title !== $was['title'] ) ) {
			return $home['code'] >= 500 ? false : null;
		}
		if ( 200 !== $home['code'] ) {
			return null;
		}
		if ( ! $was ) {
			$home['more'] = $home['say'][1];
			$was          = array( 'home' => $home, 'title' => $title, 'pages' => array() );
			$pages        = GuardNgin_Steps::step(
				'pages',
				static function () {
					foreach ( GuardNgin_Tools::sample_pages() as $name => $url ) {
						if ( 'home' !== $name && untrailingslashit( home_url( '/' ) ) !== untrailingslashit( $url ) ) {
							return array( $url, wp_login_url() );
						}
					}
					return array( wp_login_url() );
				}
			);
			foreach ( $pages as $url ) {
				$was['pages'][ $url ] = self::page( $url )['code'];
				if ( ! $was['pages'][ $url ] ) {
					return null; // Afterwards an error of this page could not be told from "as before".
				}
			}
			return $was;
		}
		if ( $good && ! $good( $home ) ) {
			return 'wait';
		}
		foreach ( $was['pages'] as $url => $code ) {
			$now = self::page( $url )['code'];
			if ( $now !== $code && $code < 500 ) {
				return $now >= 500 ? false : null;
			}
		}
		return true;
	}

	/**
	 * Title of a page.
	 *
	 * @param array $r Answer.
	 * @return string
	 */
	private static function title( $r ) {
		return preg_match( '~<title[^>]*>(.*?)</title>~is', $r['body'], $m ) ? trim( $m[1] ) : '';
	}

	/**
	 * What an earlier trial of the same lines showed.
	 *
	 * @param array     $lines Lines.
	 * @param bool|null $is    Remember this.
	 * @return bool|null Null = nothing is known.
	 */
	private static function known( $lines, $is = null ) {
		$all = get_option( self::TRIED );
		$all = array_filter(
			is_array( $all ) ? $all : array(),
			static function ( $one ) {
				return is_array( $one ) && isset( $one[0], $one[1] ) && $one[0] > time() - 2 * DAY_IN_SECONDS;
			}
		);
		$key = md5( implode( "\n", $lines ) );
		if ( null !== $is && ! GuardNgin_Site::readonly() ) {
			$all[ $key ] = array( time(), $is );
			update_option( self::TRIED, $all, false );
		}
		return isset( $all[ $key ] ) ? (bool) $all[ $key ][1] : null;
	}

	/**
	 * Try lines in a new folder in uploads, with a small text file in it. Nothing else can break there.
	 *
	 * A server can read a new .htaccess some seconds late. So there is a sign that it was read, made of lines that need the
	 * same permission as the ones to try: another type of the file, or a second file that is closed. Without the sign nothing
	 * is known.
	 *
	 * @param array         $lines Lines.
	 * @param callable|null $good  Gets the answer for the file: is it as wanted? It says null when that has another reason
	 *                             than the server. Without this function: lines that close files, they need no headers.
	 * @param callable|null $test  Asks for the file itself. Gets its address and its text, gives the same as this function.
	 * @return bool|null True = this server accepts and follows them, false = it does not, null = it cannot be said.
	 */
	public static function try_lines( $lines, $good = null, $test = null ) {
		$up = wp_get_upload_dir();
		foreach ( GuardNgin_Sight::glob( $up['basedir'] . '/' . self::TRY_DIR . '*', true ) as $left ) {
			// PHP was killed during an earlier trial.
			self::is_forgotten( $left ) && self::sweep( $left );
		}
		// What the file itself answers depends on a proxy before the server too, so that is asked each time.
		$is = $test ? null : GuardNgin_Steps::step(
			'known',
			static function () use ( $lines ) {
				return self::known( $lines );
			}
		);
		if ( null !== $is ) {
			return $is;
		}
		$sign = $good
			? array( '<IfModule mod_mime.c>', 'AddType text/x-guardngin .txt', '</IfModule>', '<IfModule mod_headers.c>', 'Header set X-GuardNgin-Try %s', '</IfModule>' )
			: array( '<Files "closed.txt">', '<IfModule mod_authz_core.c>', 'Require all denied', '</IfModule>', '<IfModule !mod_authz_core.c>', 'Order allow,deny', 'Deny from all', '</IfModule>', '</Files>' );
		list( $name, $word, $there, $since ) = GuardNgin_Steps::step(
			'trial',
			static function () use ( $up, $lines, $sign ) {
				$name      = self::TRY_DIR . strtolower( wp_generate_password( 12, false ) );
				$word      = strtolower( wp_generate_password( 20, false ) );
				self::$dir = $up['basedir'] . '/' . $name;
				$text      = implode( "\n", array_merge( $lines, str_replace( '%s', $word, $sign ), array( '' ) ) );
				// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- the result is looked at.
				$there = @mkdir( self::$dir, 0755 );
				foreach ( array( '.htaccess' => $text, 'test.txt' => $word, 'closed.txt' => $word ) as $file => $content ) {
					$there = $there && strlen( $content ) === @file_put_contents( self::$dir . '/' . $file, $content );
				}
				// phpcs:enable
				return array( $name, $word, $there, self::now() );
			}
		);
		self::$dir = $up['basedir'] . '/' . $name;
		$url       = set_url_scheme( $up['baseurl'], (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) ) . '/' . $name;
		$end       = $since + ( self::$until && ! GuardNgin_Steps::is_on() ? min( self::TRIAL, self::left() - 1 ) : self::TRIAL );
		for ( $n = 1; $there; $n++ ) {
			$late = self::is_late( $end, $n );
			if ( $test ) {
				$is = $test( $url . '/test.txt', $word );
				if ( $is || $late ) {
					break;
				}
				self::pause( 1 );
				continue;
			}
			$r = self::page(
				$url . '/test.txt',
				static function ( $r ) {
					return substr( trim( $r['body'] ), 0, 50 );
				}
			);
			if ( 500 === $r['code'] ) {
				$is = false; // The others, like 503 and 508, say that the server has too much work.
			} elseif ( 200 === $r['code'] && $word === $r['say'] ) {
				if ( $good ) {
					$sent = array( $word ) === self::header( $r, 'x-guardngin-try' );
					if ( $sent || 0 === strpos( implode( self::header( $r, 'content-type' ) ), 'text/x-guardngin' ) ) {
						$is = $sent ? $good( $r ) : false;
						if ( null === $is ) {
							break;
						}
					}
				} else {
					$code = self::page( $url . '/closed.txt' )['code'];
					$is   = in_array( $code, array( 401, 403, 404 ), true ) ? true : ( 500 === $code ? false : null );
				}
			}
			if ( null !== $is || $late ) {
				break;
			}
			self::pause( 1 );
		}
		self::sweep( self::$dir );
		self::$dir = '';
		null === $is || $test || self::known( $lines, $is );
		return $is;
	}

	/**
	 * Was this made more than an hour ago? Then the process that needed it was killed.
	 *
	 * @param string $path File or folder.
	 * @return bool
	 */
	private static function is_forgotten( $path ) {
		$time = GuardNgin_Sight::ask( 'filemtime', $path );
		return $time && $time < time() - HOUR_IN_SECONDS;
	}

	/**
	 * Is the time over in which a server must follow a new file? On a slow website not before the third try.
	 *
	 * @param float $end Time.
	 * @param int   $n   Number of this try.
	 * @return bool
	 */
	private static function is_late( $end, $n ) {
		return GuardNgin_Steps::step(
			'late',
			static function () use ( $end, $n ) {
				return self::now() >= $end && ( $n > 2 || ! GuardNgin_Steps::is_on() );
			}
		);
	}

	/**
	 * Take such a folder away. Only the files that GuardNgin puts there.
	 *
	 * @param string $dir Folder.
	 */
	private static function sweep( $dir ) {
		if ( $dir && is_dir( $dir ) && false === GuardNgin_Sight::ask( 'is_link', $dir ) && 0 === strpos( basename( $dir ), self::TRY_DIR ) ) {
			foreach ( array( '/test.txt', '/closed.txt', '/.htaccess' ) as $name ) {
				is_file( $dir . $name ) && wp_delete_file( $dir . $name );
			}
			@rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- not when somebody put something there.
		}
	}

	// ---------------------------------------------------------------- The file.

	/**
	 * Does this server not read .htaccess at all, as far as PHP knows?
	 *
	 * @return bool
	 */
	public static function is_nginx() {
		return isset( $_SERVER['SERVER_SOFTWARE'] ) && false !== stripos( (string) $_SERVER['SERVER_SOFTWARE'], 'nginx' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared.
	}

	/**
	 * Content of a file.
	 *
	 * @param string $file Path.
	 * @return string|null|false Null = there is none, false = PHP may not read it.
	 */
	public static function read( $file ) {
		clearstatcache( true, $file );
		if ( ! GuardNgin_Sight::there( $file, $sure ) ) {
			return $sure ? null : false;
		}
		return GuardNgin_Sight::is_file( $file ) && GuardNgin_Sight::readable( $file ) ? GuardNgin_Sight::text( $file ) : false;
	}

	/**
	 * Has PHP every function that a safe change needs? A new file with wrong rights would stop the website. This is no gap in a
	 * check: the check itself does not need them.
	 *
	 * @return bool
	 */
	public static function is_able() {
		$need = array( 'file_get_contents', 'file_put_contents', 'fopen', 'flock', 'chmod', 'rename', 'unlink', 'stat', 'is_link', 'fileperms', 'fileowner', 'filegroup', 'base64_encode', 'base64_decode' );
		return array_filter( $need, 'function_exists' ) === $need;
	}

	/**
	 * Why can GuardNgin not change this file safely?
	 *
	 * @param string $file Path.
	 * @return string Reason, empty when it can.
	 */
	public static function blocked( $file ) {
		if ( self::is_nginx() ) {
			return 'This server (Nginx) does not read .htaccess.';
		}
		if ( ! self::is_able() ) {
			return 'The hosting company has switched off functions of PHP that a safe change of the file .htaccess needs.';
		}
		$text = self::read( $file );
		$is   = GuardNgin_Sight::ask( 'stat', $file );
		if ( GuardNgin_Sight::ask( 'is_link', $file ) || ( is_file( $file ) && is_array( $is ) && 1 < $is['nlink'] ) ) {
			return 'The file .htaccess is a link to another file.';
		}
		if ( false === $text || ! wp_is_writable( dirname( $file ) ) || ( null !== $text && ! wp_is_writable( $file ) ) ) {
			return 'WordPress may not change the file .htaccess.';
		}
		return strlen( (string) $text ) > self::MAX ? 'The file .htaccess is much larger than usual.' : '';
	}

	/**
	 * Put a new content in the place of the old one, test the website, and put the old one back unless the test says yes.
	 *
	 * @param string      $file Path.
	 * @param string|null $was  Content that the new one was made from. When the file has another one now, nothing is written.
	 * @param string|null $text New content. Null = delete the file.
	 * @param callable    $test Gives true, false = an error, null = it cannot be said, "wait" = the server may follow later.
	 * @param bool        $new  Is a good answer a proof of the new file? Else it only counts after the time that a slow server needs.
	 * @return string Empty = it stays. busy (somebody else changes it, nothing written), write, error, unsure, deaf (the server
	 *                does not follow), seldom (see SELDOM), left (the old content could not come back).
	 */
	public static function change( $file, $was, $text, $test, $new = true ) {
		// With time for the first question: when the website is broken now, it goes back in this same request.
		$done = GuardNgin_Steps::step(
			'change',
			static function () use ( $file, $was, $text, $new ) {
				GuardNgin_Pace::ready(); // lane gentle: before the change, so that its first question comes at once.
				return self::begin( $file, $was, $text, $new );
			},
			GuardNgin_Pace::need() + 3 + GuardNgin_Pace::wait() // lane slow
		);
		if ( ! is_array( $done ) ) {
			return $done;
		}
		if ( self::$mine !== $done['key'] ) {
			// A later request of the same work.
			$keep = self::kept();
			if ( ! $keep || $keep['key'] !== $done['key'] ) {
				// The next step came too late, and the old content is back. With the new content it was proven already, and PHP
				// stopped right after that.
				return ! $keep && self::read( $file ) === $text ? '' : 'unsure';
			}
			self::$mine  = $done['key'];
			self::$wrote = array( 'file' => $file, 'was' => $was, 'sum' => null === $text ? '' : md5( $text ), 'set' => self::set( $file, $was, $text ) );
		}
		for ( $n = 1; true; $n++ ) {
			$late = self::is_late( $done['time'] + self::SLOW, $n );
			$is   = $test();
			if ( 'wait' !== $is && ( true !== $is || $new || $late ) ) {
				break;
			}
			if ( $late ) {
				return self::stop( 'deaf' );
			}
			if ( ! GuardNgin_Steps::is_on() && self::left() < 2 ) {
				return self::stop( 'unsure' );
			}
			self::pause( $new ? 1 : 3 );
		}
		if ( true !== $is ) {
			return self::stop( false === $is ? 'error' : 'unsure' );
		}
		// The same process still has the old content, and nobody has written into the file that is gone now.
		$keep = self::kept();
		if ( ! $keep || $keep['key'] !== self::$mine || null !== self::lost( $keep['file'] ) ) {
			return self::stop( 'busy' );
		}
		self::forget( $keep );
		self::$mine  = '';
		self::$wrote = array();
		self::shut();
		return '';
	}

	/**
	 * The first step of a change: keep the old content, and write the new one.
	 *
	 * @param string      $file See change().
	 * @param string|null $was  See change().
	 * @param string|null $text See change().
	 * @param bool        $new  See change().
	 * @return array|string key and time of the change, or why there is none.
	 */
	private static function begin( $file, $was, $text, $new ) {
		if ( GuardNgin_Steps::is_seldom() ) {
			return 'seldom';
		}
		if ( self::stuck() || ( ! GuardNgin_Steps::is_on() && self::left() < ( $new ? self::LEAST : self::SLOW + 2 ) ) ) {
			return self::kept() ? 'busy' : 'unsure';
		}
		self::$wrote = array();
		self::$mine  = wp_generate_password( 20, false );
		$keep       = array( 'time' => (int) self::now(), 'key' => self::$mine, 'file' => $file, 'was' => null === $was ? null : base64_encode( $was ), 'sum' => null === $text ? '' : md5( $text ), 'set' => self::set( $file, $was, $text ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- any bytes must survive the database.
		if ( 0 === self::claim( $keep ) ) {
			self::$mine = '';
			return 'busy'; // Another process was faster.
		}
		if ( self::kept() !== $keep || ( null !== $was && ! self::beside( $file, $was ) ) ) {
			return self::stop( 'write' );
		}
		GuardNgin_Steps::open( self::$mine );
		if ( ! self::put( $file, $text, $was, true ) ) {
			return self::stop( self::read( $file ) === $was ? 'write' : 'busy' );
		}
		return array( 'key' => self::$mine, 'time' => self::now() );
	}

	/**
	 * The change does not stay.
	 *
	 * @param string $why Reason.
	 * @return string The same, or left: it could not go back.
	 */
	private static function stop( $why ) {
		$key = self::$mine;
		self::end();
		$keep = self::kept();
		return $keep && $keep['key'] === $key && isset( $keep['tries'] ) ? 'left' : $why;
	}

	/**
	 * Take the note for this change, when nobody else has it. MySQL lets only one process write the row.
	 *
	 * @param array $keep Note.
	 * @return int|false 0 = another process has it.
	 */
	private static function claim( $keep ) {
		global $wpdb;
		$n = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES (%s, %s, 'yes')", self::OPEN, maybe_serialize( $keep ) ) );
		// WordPress does not know of this row yet.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( self::OPEN, 'options' );
		return false === $n ? false : (int) $n;
	}

	/**
	 * Which own lines does a change of the .htaccess in the public folder change?
	 *
	 * @param string      $file Path.
	 * @param string|null $was  Content before.
	 * @param string|null $text New content.
	 * @return array|null Lines before and after, see GuardNgin_Headers::here(), and did the rule for https come, the one for logs, the one for settings files? Null =
	 *                    another file.
	 */
	private static function set( $file, $was, $text ) {
		return GuardNgin_Headers::file() === $file ? array( GuardNgin_Headers::here( (string) $was ), GuardNgin_Headers::here( (string) $text ), GuardNgin_Https::with( (string) $was, false ) === $was && GuardNgin_Https::with( (string) $text, false ) !== $text, /* lane log */ ! GuardNgin_Logs::has( $was ) && GuardNgin_Logs::has( $text ), ! GuardNgin_Ini_Rule::has( $was ) && GuardNgin_Ini_Rule::has( $text ) ) : null;
	}

	/**
	 * The content without a change. When somebody else changed the file in the meantime, only the own lines go back, and only
	 * those that are still as this change wrote them.
	 *
	 * @param array             $change file, was, text or sum, set.
	 * @param string|null|false $now    Content of now.
	 * @return string|null|false False = it cannot be told what belongs to the change.
	 */
	private static function before( $change, $now ) {
		if ( ( is_string( $now ) ? md5( $now ) : '' ) === $change['sum'] ) {
			return $change['was'];
		}
		if ( ! is_string( $now ) || GuardNgin_Headers::file() !== $change['file'] ) {
			return $now;
		}
		$set = empty( $change['set'] ) ? array( GuardNgin_Headers::here( (string) $change['was'] ), GuardNgin_Headers::here( $now ) ) : $change['set'];
		$now = empty( $set[2] ) ? $now : GuardNgin_Https::with( $now, false );
		if ( ! empty( $set[2] ) && GuardNgin_Https::has_core( $now ) ) {
			return false;
		}
		$now = empty( $set[3] ) ? $now : GuardNgin_Logs::with( $now, false ); // lane log
		$now = empty( $set[4] ) ? $now : GuardNgin_Ini_Rule::with( $now );
		return GuardNgin_Headers::back_to( $now, $set[0], $set[1], (string) $change['was'] );
	}

	/**
	 * Write a file that nobody else can read before it has its rights.
	 *
	 * @param string $file   Path.
	 * @param string $text   Content.
	 * @param int    $rights Rights.
	 * @return bool
	 */
	private static function write( $file, $text, $rights ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
		return 0 === @file_put_contents( $file, '' ) && @chmod( $file, $rights ) && strlen( $text ) === @file_put_contents( $file, $text );
	}

	/**
	 * Keep the old content beside the file, for a person of the hosting company.
	 *
	 * @param string $file Path.
	 * @param string $was  Content.
	 * @return bool
	 */
	private static function beside( $file, $was ) {
		return false === GuardNgin_Sight::ask( 'is_link', $file . self::BESIDE ) && self::write( $file . self::BESIDE, $was, 0600 );
	}

	/**
	 * Write the file, or delete it. The new content goes in a file beside it, is read again, and takes the place in one step.
	 * Right before that the file must still have the content that is expected.
	 *
	 * @param string      $file   Path.
	 * @param string|null $text   Content.
	 * @param string|null $expect Content of now.
	 * @param bool        $mine   Is it the change that this process makes, and not the way back?
	 * @return bool Does the file have the new content now?
	 */
	public static function put( $file, $text, $expect, $mine = false ) {
		if ( ! self::is_able() ) {
			return false;
		}
		$tmp = $file . GuardNgin_Rules::tail();
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- the result is read again.
		foreach ( GuardNgin_Sight::glob( $file . '.*.gn-tmp' ) as $left ) {
			// Of a process that was killed. A new one can belong to a process that works at this moment.
			is_file( $left ) && self::is_forgotten( $left ) && @unlink( $left );
		}
		self::shut();
		// WordPress locks the file while it writes. Whoever waits for this lock writes into the old file: see lost().
		$h = null === $expect ? null : @fopen( $file, 'rb' );
		if ( null !== $expect && ( ! $h || ! flock( $h, LOCK_EX | LOCK_NB ) ) ) {
			$h && fclose( $h );
			return false;
		}
		$done = false;
		if ( null !== $text ) {
			$ok = self::write( $tmp, $text, 0600 ) && file_get_contents( $tmp ) === $text && @chmod( $tmp, $h ? fileperms( $file ) & 0777 : 0644 );
			// A file with another owner is one that the server may refuse, or that its owner cannot change any more.
			clearstatcache();
			$ok = $ok && ( ! $h || ( fileowner( $tmp ) === fileowner( $file ) && ( filegroup( $tmp ) === filegroup( $file ) || @chgrp( $tmp, filegroup( $file ) ) ) ) );
			if ( $ok && self::read( $file ) === $expect ) {
				if ( $mine ) {
					// Before the step: PHP can stop right after it.
					self::$wrote = array( 'file' => $file, 'was' => $expect, 'sum' => md5( $text ), 'set' => self::set( $file, $expect, $text ) );
				}
				$done = @rename( $tmp, $file );
				if ( ! $done && $mine ) {
					self::$wrote = array();
				}
			}
			is_file( $tmp ) && @unlink( $tmp );
		} elseif ( self::read( $file ) === $expect && null !== $expect ) {
			$done = @unlink( $file );
		}
		if ( $h ) {
			flock( $h, LOCK_UN );
			self::$old = array( $h, $expect, $file );
			$done || self::shut(); // The file is still the same one: what is in it now was not written into an old one.
		}
		// phpcs:enable
		return self::read( $file ) === $text;
	}

	/**
	 * What another program wrote into the old file, after the new one had taken its place.
	 *
	 * @param string $file The file that is asked about. put() also writes other ones.
	 * @return string|null Null = nothing.
	 */
	private static function lost( $file ) {
		if ( ! self::$old || self::$old[2] !== $file ) {
			return null;
		}
		rewind( self::$old[0] );
		$now = (string) stream_get_contents( self::$old[0] );
		return $now === self::$old[1] || '' === $now ? null : $now;
	}

	/** Close the old file. */
	private static function shut() {
		self::$old && fclose( self::$old[0] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		self::$old = array();
	}

	// ---------------------------------------------------------------- A change that is not proven.

	/**
	 * The kept old content, asked from the database itself: another process may have changed it.
	 *
	 * @return array|null time, key, file, was, sum. After a failed try also tries and next.
	 */
	private static function kept() {
		global $wpdb;
		$keep = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s LIMIT 1", self::OPEN ) ) );
		return is_array( $keep ) && isset( $keep['time'], $keep['key'], $keep['file'], $keep['sum'] ) && array_key_exists( 'was', $keep ) ? $keep : null;
	}

	/**
	 * It is over: nothing has to be kept any more.
	 *
	 * @param array $keep See kept().
	 */
	private static function forget( $keep ) {
		delete_option( self::OPEN );
		is_file( $keep['file'] . self::BESIDE ) && wp_delete_file( $keep['file'] . self::BESIDE );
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
		return isset( $keep['next'] ) || ( $keep['time'] < self::now() - self::WAIT && ! GuardNgin_Steps::holds( $keep['key'] ) ) ? ! self::back() : true;
	}

	/**
	 * Put the old content back. It is only forgotten when the file reads as it must. Otherwise it is tried again later.
	 *
	 * @return bool
	 */
	public static function back() {
		$keep = self::kept();
		if ( ! $keep ) {
			return true;
		}
		$was  = null === $keep['was'] ? null : base64_decode( $keep['was'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$lost = self::lost( $keep['file'] );
		$now  = self::read( $keep['file'] );
		$goal = null !== $lost && is_string( $now ) && md5( $now ) === $keep['sum'] ? $lost : self::before( array( 'was' => $was ) + $keep, $now );
		// A file that was there before is never deleted.
		if ( $now === $goal || ( false !== $goal && ( null !== $goal || null === $was ) && self::put( $keep['file'], $goal, $now ) ) ) {
			self::forget( $keep );
			return true;
		}
		$keep['tries'] = isset( $keep['tries'] ) ? $keep['tries'] + 1 : 1;
		$keep['next']  = (int) self::now() + array( 1, 10, 60, 600, 1440 )[ min( 4, $keep['tries'] - 1 ) ] * MINUTE_IN_SECONDS;
		update_option( self::OPEN, $keep, true );
		return false;
	}

	/**
	 * Did the way back fail? The note stays, and it is tried again.
	 *
	 * @return bool
	 */
	public static function is_left() {
		return isset( self::kept()['tries'] );
	}

	/**
	 * The file of a change that could not be put back.
	 *
	 * @return string Path, empty when there is none.
	 */
	public static function stuck_file() {
		$keep = self::kept();
		return $keep ? (string) $keep['file'] : '';
	}

	/**
	 * PHP was killed during a change: another request puts the old content back. Does not disturb a change that is still
	 * running, or that waits for its next request, and gives up after five tries. Then the checks go on with it.
	 */
	public static function finish() {
		$keep = self::kept();
		if ( ! $keep ) {
			delete_option( self::OPEN ); // Nothing that can be used. It must not be looked at in every request.
			return;
		}
		if ( ( isset( $keep['next'] ) ? $keep['next'] : $keep['time'] + self::WAIT ) <= self::now() && ( ! isset( $keep['tries'] ) || $keep['tries'] < 5 ) && ( isset( $keep['next'] ) || ! GuardNgin_Steps::holds( $keep['key'] ) ) ) {
			self::back();
		}
	}
}
