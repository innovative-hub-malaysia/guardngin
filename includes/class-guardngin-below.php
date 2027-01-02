<?php
/**
 * lane look156. Folders in uploads that have rules of their own: does a PHP file open there, and which way closes them on this server?
 *
 * The rewrite rule in uploads/.htaccess does not count in a folder that has rewrite rules of its own. Servers differ in what they hand
 * down to such a folder, and LiteSpeed looks at <FilesMatch> only for a file that is really there. So nothing is guessed: a folder for
 * the test, for some seconds, gets every way at once, each with a real PHP file under it, and the website is asked. Only the way that
 * works there is written in uploads/.htaccess. When none does, each of these folders gets our own line in its own .htaccess.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Below
 */
class GuardNgin_Below {

	/** Start of the name of the folder for a test. */
	const PROBE = 'guardngin-test-';

	/** After so many seconds such a folder was left by a PHP that was killed. */
	const LOST = 120;

	/** So many folders are asked, and so long an answer about one of them is good. It is asked again at once when a file changes. */
	const MOST = 5;
	const DAYS = 7;

	/** A folder whose file somebody writes anew again and again gets our line so many times. */
	const TIMES = 3;

	/** Our line in the .htaccess of a folder. Before everything else in it: a rule of the folder can end the work of the server. */
	const OWN = array(
		'# BEGIN GuardNgin',
		'# No PHP file may open in this folder',
		'<IfModule mod_rewrite.c>',
		'RewriteEngine On',
		GuardNgin_Rules::PHP[0],
		'</IfModule>',
		'# END GuardNgin',
	);

	/** What the ways are called in History. */
	const SAYS = array(
		'require' => 'Way: "Require all denied" in uploads/.htaccess.',
		'deny'    => 'Way: "Deny from all" in uploads/.htaccess.',
		'own'     => 'Way: a line of GuardNgin in the .htaccess of the folder itself.',
	);

	/**
	 * Folders for a test that this request has made. They go when PHP stops.
	 *
	 * @var array
	 */
	private static $tests = array();

	/**
	 * The folder for the test of a way. Under "o" in it is a folder that only uploads/.htaccess can close.
	 *
	 * @var array Path in uploads and word.
	 */
	private static $probe = array();

	/**
	 * Is this request just trying our line in some folders?
	 *
	 * @var bool
	 */
	private static $trying = false;

	/**
	 * Path of something in uploads.
	 *
	 * @param string $name Path in uploads.
	 * @return string
	 */
	private static function path( $name ) {
		return wp_get_upload_dir()['basedir'] . '/' . $name;
	}

	/**
	 * The PHP file of a test. All it does is to say its word backwards.
	 *
	 * @param string $word 20 small letters and digits.
	 * @return string
	 */
	private static function program( $word ) {
		return "<?php\n// Test of GuardNgin, for some seconds. It says one word.\necho strrev( '$word' );\n";
	}

	/**
	 * lane two-flaws. Is this a PHP file of our own test? When PHP is killed in the middle of one, its folder stays until sweep() takes it away,
	 * and nobody may take it for a break-in.
	 *
	 * The name proves nothing, because everybody can name a folder so. The whole content does: it is our text from the first letter to the last
	 * one, and only 20 small letters and digits in it are free. Such a file does nothing but say them, whoever wrote it. So no note is needed
	 * that could be missing after a kill, or that somebody could write into the database. An empty file is from a kill before the text was in.
	 *
	 * @param string $file Path.
	 * @return bool
	 */
	public static function is_own( $file ) {
		$base = wp_normalize_path( self::path( '' ) );
		$file = wp_normalize_path( $file );
		return 0 === strpos( $file, $base ) && preg_match( '~\A' . self::PROBE . '[a-z0-9]{12}(?:/(?:in|o|require|deny|own|d\d))+/x\.php\z~', substr( $file, strlen( $base ) ) ) && self::is_program( $file );
	}

	/**
	 * Is the whole content of this file the one of a test? Also for the tests in a cache folder, see GuardNgin_Cache_Rule::tested(). The caller
	 * knows the place.
	 *
	 * @param string $file Path.
	 * @return bool
	 */
	public static function is_program( $file ) {
		if ( false !== GuardNgin_Sight::ask( 'is_link', $file ) ) {
			return false;
		}
		clearstatcache( true, $file );
		$size = GuardNgin_Sight::ask( 'filesize', $file );
		if ( 0 === $size ) {
			return true;
		}
		// The size first: of a longer file nobody reads only the beginning.
		$text = strlen( self::program( str_repeat( 'a', 20 ) ) ) === $size ? GuardNgin_Sight::text( $file ) : '';
		return 1 === preg_match( "~strrev\( '([a-z0-9]{20})' \)~", $text, $m ) && self::program( $m[1] ) === $text;
	}

	/**
	 * Make a folder for a test.
	 *
	 * @param array $all Name => what stands in the .htaccess of each level, null = no such file. The PHP file is in the last one.
	 * @return array Path in uploads and word. Empty = it could not be made.
	 */
	private static function make( $all ) {
		static $ready = false;
		if ( ! $ready ) {
			$ready = true;
			register_shutdown_function( array( __CLASS__, 'clear' ) );
		}
		if ( GuardNgin_Runner::readonly() ) {
			return array();
		}
		self::sweep();
		$path          = self::PROBE . strtolower( wp_generate_password( 12, false ) );
		$word          = strtolower( wp_generate_password( 20, false ) );
		self::$tests[] = $path;
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- the result counts.
		$put = static function ( $file, $text ) {
			$is = strlen( $text ) === @file_put_contents( $file, $text );
			$is && @chmod( $file, 0644 );
			return $is;
		};
		$dir = self::path( $path );
		if ( ! @mkdir( $dir ) ) {
			return array();
		}
		@chmod( $dir, 0755 );
		foreach ( $all as $name => $levels ) {
			$at = "$dir/$name";
			foreach ( $levels as $n => $text ) {
				$at .= $n ? '/in' : '';
				if ( ! @mkdir( $at ) ) {
					return array();
				}
				@chmod( $at, 0755 );
				if ( null !== $text && ! $put( "$at/.htaccess", $text ) ) {
					return array();
				}
			}
			if ( ! $put( "$at/w.txt", $word ) || ! $put( "$at/x.php", self::program( $word ) ) ) {
				return array();
			}
		}
		// phpcs:enable
		return array( $path, $word );
	}

	/** Take away what this request has made, and what a killed one has left. */
	public static function clear() {
		foreach ( self::$tests as $path ) {
			self::drop( self::path( $path ) );
		}
		self::$tests = array();
		self::$probe = array();
	}

	/** Take away what a killed request has left. A folder with our name and somebody else's PHP file in it stays as it is: it can be a proof. */
	public static function sweep() {
		foreach ( GuardNgin_Sight::glob( self::path( self::PROBE . '*' ), true ) as $dir ) {
			$made = GuardNgin_Sight::ask( 'filemtime', $dir );
			if ( preg_match( '~/' . self::PROBE . '[a-z0-9]{12}$~', $dir ) && ! in_array( basename( $dir ), self::$tests, true ) && $made && $made < time() - self::LOST && ! self::has_foreign( $dir ) ) {
				self::drop( $dir );
			}
		}
	}

	/**
	 * lane two-flaws. Is there a file x.php in this folder that is not ours?
	 *
	 * @param string $dir Folder with the name of a test, or one in it.
	 * @return bool
	 */
	private static function has_foreign( $dir ) {
		foreach ( (array) GuardNgin_Sight::ask( 'scandir', $dir ) as $name ) {
			$path = "$dir/$name";
			if ( 'x.php' === $name ? ! self::is_own( $path ) : preg_match( '~^(?:in|o|require|deny|own|d\d)$~', (string) $name ) && false === GuardNgin_Sight::ask( 'is_link', $path ) && is_dir( $path ) && self::has_foreign( $path ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Delete one folder for a test. Only the names that a test makes.
	 *
	 * @param string $dir Path.
	 */
	private static function drop( $dir ) {
		if ( false !== GuardNgin_Sight::ask( 'is_link', $dir ) || ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) GuardNgin_Sight::ask( 'scandir', $dir ) as $name ) {
			if ( in_array( $name, array( 'x.php', 'w.txt', '.htaccess' ), true ) ) {
				wp_delete_file( "$dir/$name" );
			} elseif ( preg_match( '~^(?:in|o|require|deny|own|d\d)$~', (string) $name ) ) {
				self::drop( "$dir/$name" );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- it stays when something else is in it.
	}

	/**
	 * Does the PHP file in this folder of a test open?
	 *
	 * @param array  $test See make().
	 * @param string $name Folder in it.
	 * @return bool|null False = refused. True = it runs, or the server shows its text. Null = it cannot be said.
	 */
	private static function opens( $test, $name ) {
		$r = GuardNgin_Rules::file_answer( $test[0] . '/' . $name . '/x.php' );
		if ( false !== strpos( $r['body'], strrev( $test[1] ) ) || false !== strpos( $r['body'], $test[1] ) ) {
			return true;
		}
		if ( in_array( $r['code'], array( 401, 403 ), true ) ) {
			return false;
		}
		// "Not found" is a way to say no: the file is there. Only when the file beside it opens.
		return in_array( $r['code'], array( 404, 410 ), true ) && self::says( $test, $name ) ? false : null;
	}

	/**
	 * Does the text file in this folder of a test open?
	 *
	 * @param array  $test See make().
	 * @param string $name Folder in it.
	 * @return bool
	 */
	private static function says( $test, $name ) {
		$r = GuardNgin_Rules::file_answer( $test[0] . '/' . $name . '/w.txt' );
		return 200 === $r['code'] && $test[1] === trim( $r['body'] );
	}

	/**
	 * Which way closes a folder with rules of its own on this server? It is tried in a folder for the test, and uploads/.htaccess is as before.
	 *
	 * @param bool $long Wait as long as for a changed file. A rule that is not there yet is more important: its own test needs the time.
	 * @return string|null require, deny or own. "none" = no way works. "closed" = such a folder is closed already. Null = no clear answer.
	 */
	public static function find( $long = true ) {
		$rule = "RewriteEngine On\n";
		$test = self::make(
			array(
				'o'       => array( null, $rule ),
				'require' => array( implode( "\n", GuardNgin_Rules::BELOW ) . "\n", $rule ),
				'deny'    => array( implode( "\n", GuardNgin_Rules::DENY ) . "\n", $rule ),
				'own'     => array( null, implode( "\n", self::OWN ) . "\n" . $rule ),
			)
		);
		if ( ! $test ) {
			return null;
		}
		self::$probe = $test;
		$is          = self::opens( $test, 'o/in' );
		if ( true !== $is ) {
			return false === $is && self::says( $test, 'o/in' ) ? 'closed' : null;
		}
		$end = GuardNgin_Rules::now() + ( $long ? GuardNgin_Rules::SLOW : 4 );
		do {
			$all = array();
			foreach ( array( 'require/in', 'deny/in', 'own/in' ) as $name ) {
				$all[] = self::opens( $test, $name );
				// It must close only PHP files.
				if ( false === end( $all ) && self::says( $test, $name ) ) {
					return dirname( $name );
				}
			}
			$late = GuardNgin_Rules::now() >= $end;
			if ( ! $late && ! GuardNgin_Rules::has_time( 4 ) ) {
				return null;
			}
			$late || GuardNgin_Rules::pause( 2 );
		} while ( ! $late );
		// An error of the server at a way is an answer too: it does not allow these lines. Without any answer nobody knows.
		return in_array( true, $all, true ) || self::says( $test, 'o/in' ) ? 'none' : null;
	}

	/**
	 * Is the folder of the test closed, that only the new lines in uploads/.htaccess can close?
	 *
	 * @return bool|null Null = no clear answer.
	 */
	public static function stops() {
		if ( ! self::$probe ) {
			self::$probe = self::make( array( 'o' => array( null, "RewriteEngine On\n" ) ) );
		}
		if ( ! self::$probe ) {
			return null;
		}
		$is = self::opens( self::$probe, 'o/in' );
		return null === $is ? null : ! $is;
	}

	/**
	 * Folders in uploads that have rules of their own, and where a PHP file is not refused.
	 *
	 * The rules of the folder are tried in a folder for the test, with a real PHP file: a server that looks at some lines only for a file that
	 * is there says "not found" to a made-up name. Nothing is written in the folder itself. Only when the file opens, the folder itself is asked
	 * for a made-up name, because the server can have a rule for it elsewhere. The answer is kept for some days, as long as no file changes.
	 *
	 * @param array $own Every .htaccess below uploads, see GuardNgin_Rules::folders().
	 * @param bool  $all Set to true when there was one, and each of them has an answer.
	 * @return array Folders.
	 */
	public static function open_folders( $own, &$all = false ) {
		$all = false;
		$out = array();
		if ( ! $own || ! GuardNgin_Quiet::load( 'ownrules' ) ) {
			return $out;
		}
		$known = (array) GuardNgin_Rules::state( 'seen' );
		$seen  = array();
		$ask   = array();
		$n     = 0;
		$every = true;
		$top   = GuardNgin_Sight::text( GuardNgin_Rules::file() );
		foreach ( $own as $file ) {
			$dir  = dirname( $file );
			$text = GuardNgin_Sight::text( self::path( $file ) );
			if ( ! GuardNgin_Ownrules::rewrites( $text ) && ! GuardNgin_Ownrules::runs( $text ) ) {
				continue; // The rule of the folder above counts.
			}
			if ( ++$n > self::MOST ) {
				$every = false;
				break;
			}
			$levels = array();
			$at     = '';
			foreach ( explode( '/', $dir ) as $part ) {
				$at      .= ( '' === $at ? '' : '/' ) . $part;
				$levels[] = is_file( self::path( $at . '/.htaccess' ) ) ? GuardNgin_Sight::text( self::path( $at . '/.htaccess' ) ) : null;
			}
			$sum = md5( $dir . "\n" . $top . "\n" . wp_json_encode( array_map( 'md5', array_map( 'strval', $levels ) ) ) );
			if ( isset( $known[ $sum ] ) && $known[ $sum ][0] > time() - self::DAYS * DAY_IN_SECONDS ) {
				$seen[ $sum ] = $known[ $sum ];
				if ( $known[ $sum ][1] ) {
					$out[] = $dir;
				}
				continue;
			}
			$ask[ 'd' . $n ] = array( $dir, $sum, $levels );
		}
		$test = $ask ? self::make( array_combine( array_keys( $ask ), array_column( $ask, 2 ) ) ) : array();
		foreach ( $ask as $name => $one ) {
			$is = $test ? self::opens( $test, $name . str_repeat( '/in', count( $one[2] ) - 1 ) ) : null;
			if ( false !== $is ) {
				$code = GuardNgin_Rules::file_answer( $one[0] . '/guardngin-' . strtolower( wp_generate_password( 10, false ) ) . '.php', true )['code'];
				$is   = 403 === $code ? false : ( $code && $code < 500 ? $is : null );
			}
			if ( null === $is ) {
				$every = false;
				continue;
			}
			$seen[ $one[1] ] = array( time(), $is ? 1 : 0 );
			if ( $is ) {
				$out[] = $one[0];
			}
		}
		if ( $test ) {
			self::drop( self::path( $test[0] ) );
			self::$tests = array_values( array_diff( self::$tests, array( $test[0] ) ) );
		}
		$all = $n && $every;
		$seen === $known || GuardNgin_Rules::remember( 'seen', $seen );
		return $out;
	}

	/**
	 * Of these folders, the ones that our own line can close. Only where rewrite rules are on already: else the line would wake the other rules
	 * of the folder. Not where a rule lets files run: somebody wants that there, or it is a break-in.
	 *
	 * @param array $open Folders in uploads.
	 * @return array
	 */
	public static function can_close( $open ) {
		$own = (array) GuardNgin_Rules::state( 'own' );
		$not = (array) GuardNgin_Rules::state( 'notown' );
		if ( ! $open || ! GuardNgin_Quiet::load( 'ownrules' ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$open,
				static function ( $dir ) use ( $own, $not ) {
					$file = self::path( $dir . '/.htaccess' );
					$text = GuardNgin_Sight::text( $file );
					if ( ( isset( $own[ $dir ] ) && $own[ $dir ] >= self::TIMES ) || ( isset( $not[ $dir ] ) && $not[ $dir ] > time() - GuardNgin_Rules::AGAIN ) ) {
						return false;
					}
					return preg_match( '~^\s*RewriteEngine\s+on\b~mi', $text ) && ! GuardNgin_Ownrules::runs( $text ) && false === strpos( $text, '# BEGIN GuardNgin' )
						&& false === GuardNgin_Sight::ask( 'is_link', $file ) && is_writable( $file ) && is_writable( dirname( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				}
			)
		);
	}

	/**
	 * Put our line in the .htaccess of these folders, and keep it only where the website shows that it works.
	 *
	 * @param array $dirs Folders, see can_close(). The server says no PHP file is refused there now.
	 * @return array|null Folders that are closed now. Null = no clear answer, and everything is as before.
	 */
	public static function close( $dirs ) {
		// Written down first: when PHP is killed, the next check takes the lines out again. When it only stops, this request does it.
		GuardNgin_Rules::remember( 'trying', array( time(), $dirs ) );
		self::$trying = true;
		register_shutdown_function( array( __CLASS__, 'mend' ) );
		$todo = array();
		foreach ( $dirs as $dir ) {
			$text = GuardNgin_Sight::text( self::path( $dir . '/.htaccess' ) );
			if ( self::put( $dir, $text, implode( "\n", self::OWN ) . "\n" . $text ) ) {
				$todo[] = $dir;
			}
		}
		$name = 'guardngin-' . strtolower( wp_generate_password( 10, false ) );
		$good = array();
		$mute = array();
		$end  = GuardNgin_Rules::now() + GuardNgin_Rules::SLOW;
		while ( $todo ) {
			foreach ( $todo as $n => $dir ) {
				$now          = GuardNgin_Rules::file_answer( $dir . '/' . $name . '.php', true )['code'];
				$mute[ $dir ] = ! $now;
				if ( 403 === $now ) {
					$good[] = $dir;
					unset( $todo[ $n ] );
				}
			}
			if ( ! $todo || GuardNgin_Rules::now() >= $end ) {
				break;
			}
			if ( ! GuardNgin_Rules::has_time( 3 ) ) {
				$mute = array_fill_keys( $todo, true ); // Perhaps the server needs some seconds more.
				break;
			}
			GuardNgin_Rules::pause( 2 );
		}
		$own = (array) GuardNgin_Rules::state( 'own' );
		$not = (array) GuardNgin_Rules::state( 'notown' );
		foreach ( $dirs as $dir ) {
			if ( in_array( $dir, $good, true ) ) {
				$own[ $dir ] = isset( $own[ $dir ] ) ? $own[ $dir ] + 1 : 1;
			} elseif ( empty( $mute[ $dir ] ) ) {
				$not[ $dir ] = time();
			}
		}
		$left = self::out( array_diff( $dirs, $good ) );
		GuardNgin_Rules::remember( 'own', $own );
		GuardNgin_Rules::remember( 'notown', $not );
		GuardNgin_Rules::remember( 'trying', $left ? array( 1, $left ) : null );
		GuardNgin_Rules::remember( 'seen', null );
		self::$trying = false;
		return $good || ! array_filter( $mute ) ? $good : null;
	}

	/**
	 * Take our line out of the .htaccess of these folders. Everything else in the file stays, byte by byte.
	 *
	 * @param array $dirs Folders.
	 * @return array Folders where it is still in.
	 */
	public static function out( $dirs ) {
		$left = array();
		foreach ( $dirs as $dir ) {
			$file = self::path( $dir . '/.htaccess' );
			$text = is_file( $file ) ? GuardNgin_Sight::text( $file ) : '';
			// Only our lines as we write them. What somebody has changed between the markers is not ours any more.
			$part = '~^' . implode( '\r?\n', array_map( 'preg_quote', self::OWN ) ) . '(?:\r?\n|\z)~m';
			if ( preg_match( $part, $text ) && ! self::put( $dir, $text, preg_replace( $part, '', $text, 1 ) ) ) {
				$left[] = $dir;
			}
		}
		return $left;
	}

	/**
	 * In which folders is our line? The files say it, not only what GuardNgin remembers: its options can come from an older backup.
	 *
	 * @return array
	 */
	public static function here() {
		GuardNgin_Rules::folders( $files );
		return array_values(
			array_filter(
				array_unique( array_merge( array_keys( (array) GuardNgin_Rules::state( 'own' ) ), array_map( 'dirname', (array) $files ) ) ),
				static function ( $dir ) {
					$file = self::path( $dir . '/.htaccess' );
					return is_file( $file ) && false !== strpos( GuardNgin_Sight::text( $file ), self::OWN[1] );
				}
			)
		);
	}

	/**
	 * Undo: all of them.
	 *
	 * @param array $dirs See here().
	 * @return array Folders where it is still in.
	 */
	public static function undo( $dirs ) {
		$own  = (array) GuardNgin_Rules::state( 'own' );
		$left = self::out( $dirs );
		GuardNgin_Rules::remember( 'own', array_intersect_key( $own, array_flip( $left ) ) );
		GuardNgin_Rules::remember( 'seen', null );
		return $left;
	}

	/** PHP stopped while our line was tried in some folders: take it out again. */
	public static function mend() {
		$try = GuardNgin_Rules::state( 'trying' );
		if ( is_array( $try ) && ( self::$trying || $try[0] < time() - self::LOST ) && ! GuardNgin_Runner::readonly() ) {
			self::$trying = false;
			$left = self::out( (array) $try[1] );
			GuardNgin_Rules::remember( 'trying', $left ? array( 1, $left ) : null );
		}
		GuardNgin_Runner::readonly() || self::sweep();
	}

	/**
	 * Write the .htaccess of a folder in one step: the new content goes in a file beside it, is read again, and takes its place.
	 *
	 * @param string $dir  Folder.
	 * @param string $was  What must be in it now.
	 * @param string $text New content.
	 * @return bool
	 */
	private static function put( $dir, $was, $text ) {
		$file = self::path( $dir . '/.htaccess' );
		$tmp  = $file . GuardNgin_Rules::tail();
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- the result is read again.
		$ok = false;
		if ( strlen( $text ) === @file_put_contents( $tmp, $text ) && file_get_contents( $tmp ) === $text && file_get_contents( $file ) === $was ) {
			@chmod( $tmp, fileperms( $file ) & 0777 );
			$ok = @rename( $tmp, $file );
		}
		clearstatcache();
		if ( is_file( $tmp ) ) {
			@unlink( $tmp );
		}
		return $ok && file_get_contents( $file ) === $text;
		// phpcs:enable
	}
}
