<?php
/**
 * Changes a .htaccess outside uploads without ever leaving one behind that the server does not accept: such a file answers
 * 500 for everything below it, and in the public folder WordPress could not repair it any more.
 *
 * So the new lines are tried in a folder of their own in uploads first. Then the old content is kept in an option and in a
 * file, the new one takes its place in one step, and the website is tested. Anything but a clear yes puts the old one back.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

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

	/** Seconds: a whole change, how late a server follows a new file, and after how long another request puts it back. */
	const LIMIT = 28;
	const SLOW  = 12;
	const WAIT  = 60;

	/** A larger file is not the usual one: a person looks first. */
	const MAX = 200 * KB_IN_BYTES;

	/** Key of the change that this process makes. @var string */
	private static $mine = '';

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
		GuardNgin_Rules::$clock ? call_user_func( GuardNgin_Rules::$clock[1], $seconds ) : usleep( (int) ( 1000000 * $seconds ) );
	}

	/**
	 * Do a change with a limit for all its questions together. PHP goes on when the browser does not wait any more.
	 *
	 * @param callable $do Work.
	 * @return mixed What it gives back.
	 */
	public static function timed( $do ) {
		static $ready = false;
		if ( ! $ready ) {
			$ready = true;
			// Also when PHP stops with an error or after its last second.
			register_shutdown_function( array( __CLASS__, 'end' ) );
		}
		$ignore      = ignore_user_abort( true );
		self::$until = self::now() + self::LIMIT;
		try {
			return $do();
		} finally {
			self::end();
			self::$until = 0;
			ignore_user_abort( (bool) $ignore );
		}
	}

	/**
	 * Seconds left for the change that is running.
	 *
	 * @return float
	 */
	public static function left() {
		return self::$until - self::now();
	}

	/** Whatever is not finished goes back. */
	public static function end() {
		self::sweep( self::$dir );
		self::$dir = '';
		if ( self::$mine ) {
			$keep = self::kept();
			if ( $keep && $keep['key'] === self::$mine ) {
				self::back();
			}
		}
		self::$mine = '';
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
		$time = self::$until ? min( 6, self::left() / ( 1 + $hops ) ) : 6;
		if ( $time < 0.5 ) {
			return array( 'code' => 0, 'body' => '', 'headers' => array(), 'error' => 'no time left', 'slow' => 0 );
		}
		return GuardNgin_Tools::get( $as_is ? $url : add_query_arg( 'guardngin', wp_rand(), $url ), array( 'timeout' => $time, 'redirection' => $hops, 'sslverify' => true ) );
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
	 * @return array|bool|string|null Before: home, title, pages (address => code), null when there is nothing to compare with.
	 *                         After: true = as good as before, false = a page has an error now, "wait" = the server does not
	 *                         follow yet, null = it cannot be said.
	 */
	public static function look( $was = null, $good = null ) {
		$home  = self::ask( home_url( '/' ), 1 );
		$title = self::title( $home );
		if ( $was && ( 200 !== $home['code'] || $title !== $was['title'] ) ) {
			return $home['code'] >= 500 ? false : null;
		}
		if ( 200 !== $home['code'] ) {
			return null;
		}
		if ( ! $was ) {
			$pages = array( wp_login_url() );
			foreach ( GuardNgin_Tools::sample_pages() as $name => $url ) {
				if ( 'home' !== $name && untrailingslashit( home_url( '/' ) ) !== untrailingslashit( $url ) ) {
					array_unshift( $pages, $url );
					break;
				}
			}
			$was = array( 'home' => $home, 'title' => $title, 'pages' => array() );
			foreach ( $pages as $url ) {
				$was['pages'][ $url ] = self::ask( $url )['code'];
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
			$now = self::ask( $url )['code'];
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
	 * Try lines in a new folder in uploads, with one small text file in it. Nothing else can break there.
	 *
	 * @param array         $lines Lines.
	 * @param callable|null $good  Gets the answer for the file: is it as wanted?
	 * @param callable|null $test  Asks for the file itself. Gets its address and its text, gives the same as this function.
	 * @return bool|null True = this server accepts and follows them, false = it does not, null = it cannot be said.
	 */
	public static function try_lines( $lines, $good = null, $test = null ) {
		$up  = wp_get_upload_dir();
		$url = set_url_scheme( $up['baseurl'], (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) );
		foreach ( (array) glob( $up['basedir'] . '/' . self::TRY_DIR . '*', GLOB_ONLYDIR ) as $left ) {
			// PHP was killed during an earlier trial.
			filemtime( $left ) < time() - HOUR_IN_SECONDS && self::sweep( $left );
		}
		$name = self::TRY_DIR . strtolower( wp_generate_password( 12, false ) );
		$word = strtolower( wp_generate_password( 20, false ) );
		self::$dir = $up['basedir'] . '/' . $name;
		// The sign that the server reads this file. Not for lines without headers: a server can allow these and no headers.
		$sign = $good ? array( '<IfModule mod_headers.c>', 'Header set X-GuardNgin-Try ' . $word, '</IfModule>' ) : array();
		$text = implode( "\n", array_merge( $lines, $sign, array( '' ) ) );
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- the result is looked at.
		$there = @mkdir( self::$dir, 0755 ) && strlen( $text ) === @file_put_contents( self::$dir . '/.htaccess', $text ) && strlen( $word ) === @file_put_contents( self::$dir . '/test.txt', $word );
		// phpcs:enable
		$is  = null;
		$end = self::now() + 5;
		while ( $there ) {
			$late = self::now() >= $end;
			if ( $test ) {
				$is = $test( $url . '/' . $name . '/test.txt', $word );
				if ( $is || $late ) {
					break;
				}
				self::pause( 1 );
				continue;
			}
			$r  = self::ask( $url . '/' . $name . '/test.txt' );
			$is = $r['code'] >= 500 ? false : null;
			if ( 200 === $r['code'] && $word === trim( $r['body'] ) ) {
				// Without $good the file only has to open: these lines need no headers.
				$is = ! $good || ( array( $word ) === self::header( $r, 'x-guardngin-try' ) && $good( $r ) );
			}
			if ( $is || $late || $r['code'] >= 500 ) {
				break;
			}
			self::pause( 1 );
		}
		self::sweep( self::$dir );
		self::$dir = '';
		return $is;
	}

	/**
	 * Take such a folder away. Only the two files that GuardNgin puts there.
	 *
	 * @param string $dir Folder.
	 */
	private static function sweep( $dir ) {
		if ( $dir && is_dir( $dir ) && ! is_link( $dir ) && 0 === strpos( basename( $dir ), self::TRY_DIR ) ) {
			foreach ( array( '/test.txt', '/.htaccess' ) as $name ) {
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
		if ( ! is_file( $file ) && ! is_link( $file ) ) {
			return null;
		}
		return is_readable( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions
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
		$text = self::read( $file );
		if ( is_link( $file ) || ( is_file( $file ) && 1 < (int) @stat( $file )['nlink'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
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
	 * @return string Empty = it stays. busy (somebody else changes it, nothing written), write, error, unsure, deaf (the server does not follow).
	 */
	public static function change( $file, $was, $text, $test, $new = true ) {
		if ( self::stuck() || self::$until - self::now() < self::SLOW + 2 ) {
			return self::kept() ? 'busy' : 'unsure';
		}
		self::$mine = wp_generate_password( 20, false );
		$keep       = array( 'time' => (int) self::now(), 'key' => self::$mine, 'file' => $file, 'was' => null === $was ? null : base64_encode( $was ), 'sum' => null === $text ? '' : md5( $text ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- any bytes must survive the database.
		update_option( self::OPEN, $keep, true );
		if ( self::kept() !== $keep || ( null !== $was && ! self::beside( $file, $was ) ) ) {
			return self::stop( 'write' );
		}
		$done = self::put( $file, $text, $was );
		if ( ! $done ) {
			return self::stop( self::read( $file ) === $was ? 'write' : 'busy' );
		}
		$end = self::now() + self::SLOW;
		while ( true ) {
			$late = self::now() >= $end;
			$is   = $test();
			if ( 'wait' !== $is && ( true !== $is || $new || $late ) ) {
				break;
			}
			if ( $late ) {
				return self::stop( 'deaf' );
			}
			if ( self::$until - self::now() < 2 ) {
				return self::stop( 'unsure' );
			}
			self::pause( $new ? 1 : 3 );
		}
		if ( true !== $is ) {
			return self::stop( false === $is ? 'error' : 'unsure' );
		}
		// The same process still has the old content, and nobody has written into the file that is gone now.
		$keep = self::kept();
		if ( ! $keep || $keep['key'] !== self::$mine || null !== self::lost() ) {
			return self::stop( 'busy' );
		}
		self::forget( $keep );
		self::$mine = '';
		self::shut();
		return '';
	}

	/**
	 * The change does not stay.
	 *
	 * @param string $why Reason.
	 * @return string The same.
	 */
	private static function stop( $why ) {
		self::end();
		return $why;
	}

	/**
	 * Keep the old content beside the file, for a person of the hosting company.
	 *
	 * @param string $file Path.
	 * @param string $was  Content.
	 * @return bool
	 */
	private static function beside( $file, $was ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
		return ! is_link( $file . self::BESIDE ) && strlen( $was ) === @file_put_contents( $file . self::BESIDE, $was ) && @chmod( $file . self::BESIDE, 0600 );
	}

	/**
	 * Write the file, or delete it. The new content goes in a file beside it, is read again, and takes the place in one step.
	 * Right before that the file must still have the content that is expected.
	 *
	 * @param string      $file   Path.
	 * @param string|null $text   Content.
	 * @param string|null $expect Content of now.
	 * @return bool Does the file have the new content now?
	 */
	public static function put( $file, $text, $expect ) {
		$tmp = $file . GuardNgin_Rules::tail();
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- the result is read again.
		foreach ( (array) glob( $file . '.*.gn-tmp' ) as $left ) {
			// Of a process that was killed. A new one can belong to a process that works at this moment.
			is_file( $left ) && filemtime( $left ) < time() - HOUR_IN_SECONDS && @unlink( $left );
		}
		self::shut();
		// WordPress locks the file while it writes. Whoever waits for this lock writes into the old file: see lost().
		$h = null === $expect ? null : @fopen( $file, 'rb' );
		if ( null !== $expect && ( ! $h || ! flock( $h, LOCK_EX | LOCK_NB ) ) ) {
			$h && fclose( $h );
			return false;
		}
		if ( null !== $text ) {
			$ok = strlen( $text ) === @file_put_contents( $tmp, $text ) && file_get_contents( $tmp ) === $text && @chmod( $tmp, $h ? fileperms( $file ) & 0777 : 0644 );
			// A file with another owner is one that the server may refuse, or that its owner cannot change any more.
			clearstatcache();
			$ok = $ok && ( ! $h || ( fileowner( $tmp ) === fileowner( $file ) && ( filegroup( $tmp ) === filegroup( $file ) || @chgrp( $tmp, filegroup( $file ) ) ) ) );
			$ok && self::read( $file ) === $expect && @rename( $tmp, $file );
			is_file( $tmp ) && @unlink( $tmp );
		} elseif ( self::read( $file ) === $expect && null !== $expect ) {
			@unlink( $file );
		}
		if ( $h ) {
			flock( $h, LOCK_UN );
			self::$old = array( $h, $expect );
		}
		// phpcs:enable
		return self::read( $file ) === $text;
	}

	/**
	 * What another program wrote into the old file, after the new one had taken its place.
	 *
	 * @return string|null Null = nothing.
	 */
	private static function lost() {
		if ( ! self::$old ) {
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
		if ( ! $keep || GuardNgin_Runner::readonly() ) {
			return (bool) $keep;
		}
		return isset( $keep['next'] ) || $keep['time'] < self::now() - self::WAIT ? ! self::back() : true;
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
		$lost = self::lost();
		$now  = self::read( $keep['file'] );
		$sum  = is_string( $now ) ? md5( $now ) : '';
		if ( $sum === $keep['sum'] ) {
			$goal = null === $lost ? $was : $lost;
		} else {
			// Somebody else changed the file in the meantime: only the lines of GuardNgin go back, or nothing.
			$goal = is_string( $now ) && GuardNgin_Headers::file() === $keep['file'] ? GuardNgin_Headers::with( $now, GuardNgin_Headers::here( (string) $was ) ) : $now;
		}
		if ( $now === $goal || self::put( $keep['file'], $goal, $now ) ) {
			self::forget( $keep );
			return true;
		}
		$keep['tries'] = isset( $keep['tries'] ) ? $keep['tries'] + 1 : 1;
		$keep['next']  = (int) self::now() + array( 1, 10, 60, 600, 1440 )[ min( 4, $keep['tries'] - 1 ) ] * MINUTE_IN_SECONDS;
		update_option( self::OPEN, $keep, true );
		return false;
	}

	/**
	 * PHP was killed during a change: another request puts the old content back. Does not disturb a change that is still
	 * running, and gives up after five tries. Then the checks go on with it.
	 */
	public static function finish() {
		$keep = self::kept();
		if ( ! $keep ) {
			delete_option( self::OPEN ); // Nothing that can be used. It must not be looked at in every request.
			return;
		}
		if ( ( isset( $keep['next'] ) ? $keep['next'] : $keep['time'] + self::WAIT ) <= self::now() && ( ! isset( $keep['tries'] ) || $keep['tries'] < 5 ) ) {
			self::back();
		}
	}
}
