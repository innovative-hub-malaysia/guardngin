<?php
/**
 * The folders where All-In-One Security keeps copies of wp-config.php and .htaccess. Can a visitor open them?
 *
 * It asks for one real file of each ending and reads only the code of the answer, never what is in the file. A PHP file is never
 * asked for: the server would run it. An open folder is closed with a .htaccess of its own, and that is tested on the website.
 * All-In-One Security reads its copies from the disk, so it goes on as before.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';

/**
 * Class GuardNgin_Aios_Copies
 */
class GuardNgin_Aios_Copies {

	/** Folders in wp-content. */
	const FOLDERS = array( 'aiowps_backups', 'uploads/aios' );

	/** The file that closes a folder. The old and the new way to write it, each for the servers that know it. */
	const RULE = "# GuardNgin: copies of settings. Nobody may open them from outside.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";

	/** Start of the name of a test file, for a folder without a file that can be asked for. */
	const PROBE = 'guardngin-test-';

	/** So many seconds a server may need until it follows a new file. */
	const WAIT = 12;

	/** So many seconds stay free, to take the rule out again before the server stops PHP. */
	const ROOM = 4;

	/**
	 * The step.
	 *
	 * @return array Items.
	 */
	public static function copies() {
		$t    = 'GuardNgin_Tools';
		$open = array();
		$dark = array();
		$shut = 0;
		foreach ( self::FOLDERS as $name ) {
			$files = self::files( $name );
			if ( ! $files ) {
				continue;
			}
			GuardNgin_Site::readonly() || self::sweep( $name );
			$is = self::opens( $name, $files );
			if ( null === $is ) {
				$dark[] = 'wp-content/' . $name;
			} elseif ( $is ) {
				$open[] = $name;
			} else {
				++$shut;
			}
		}
		if ( $open ) {
			$list = 'wp-content/' . implode( ', wp-content/', $open );
			$say  = 'All-In-One Security keeps copies of important files there, such as wp-config.php or .htaccess, and a visitor who knows the name of a file can open it: ' . $list . '. ';
			foreach ( $open as $name ) {
				if ( self::foreign( $name ) ) {
					return array( $t::item( 'security-copies', 'ask', 'Visitors can open the copies that All-In-One Security keeps', $say . 'The file .htaccess there is not from GuardNgin, so it stays as it is, and it does not close the folder. Ask the hosting company to close this folder for visitors.' ) + array( 'where' => 'hosting', 'who' => 'you' ) );
				}
			}
			return array( $t::item( 'security-copies', 'fix', 'Visitors can open the copies that All-In-One Security keeps', $say . 'GuardNgin closes the folder and tests it.', 'copies-close' ) );
		}
		if ( $dark ) {
			return array( $t::item( 'security-copies', 'info', 'It could not be checked whether visitors can open the copies of All-In-One Security', 'The website gave no clear answer about ' . implode( ', ', $dark ) . '.' ) + array( 'unknown' => 'try' ) );
		}
		return $shut ? array( $t::item( 'security-copies', 'ok', 'Nobody can open the copies that All-In-One Security keeps' ) ) : array();
	}

	/**
	 * Path of a folder.
	 *
	 * @param string $name Name in FOLDERS.
	 * @return string
	 */
	private static function path( $name ) {
		return WP_CONTENT_DIR . '/' . $name;
	}

	/**
	 * The files of a folder and of the folders in it.
	 *
	 * @param string $name Name in FOLDERS.
	 * @return array Path from the folder => can it be asked for? Without the files that only close the folder.
	 */
	private static function files( $name ) {
		$out = array();
		$dir = self::path( $name );
		if ( ! GuardNgin_Sight::is_dir( $dir ) || GuardNgin_Sight::ask( 'is_link', $dir ) ) {
			return $out;
		}
		foreach ( GuardNgin_Sight::names( $dir ) as $one ) {
			$list = GuardNgin_Sight::is_dir( $dir . '/' . $one ) ? GuardNgin_Sight::names( $dir . '/' . $one ) : array( '' );
			foreach ( $list as $in ) {
				$file = '' === $in ? $one : $one . '/' . $in;
				if ( ! preg_match( '~(?:^|/)(?:\.htaccess|index\.(?:html?|php)|' . self::PROBE . '.*)$~', $file ) && GuardNgin_Sight::is_file( $dir . '/' . $file ) ) {
					// Not one that the server would run, nor one with a name that servers refuse anyway.
					$out[ $file ] = ! preg_match( '~\.(?:php\d?|phtml|phar)(?:\.|$)|(?:^|/)\.|(?:^|/)[^.]+$~i', $file );
				}
			}
		}
		return $out;
	}

	/**
	 * Is there a .htaccess that GuardNgin has not written?
	 *
	 * @param string $name Name in FOLDERS.
	 * @return bool
	 */
	private static function foreign( $name ) {
		$file = self::path( $name ) . '/.htaccess';
		return GuardNgin_Sight::is_file( $file ) && self::RULE !== GuardNgin_Sight::text( $file );
	}

	/**
	 * Can a visitor open a file there?
	 *
	 * @param string $name  Name in FOLDERS.
	 * @param array  $files See files().
	 * @return bool|null Null = the website gave no clear answer.
	 */
	private static function opens( $name, $files ) {
		$mine = '';
		$all  = array();
		foreach ( array_keys( array_filter( $files ) ) as $file ) {
			// A server can refuse .sql and give out .zip. Numbers in an ending are often a date: that is one kind.
			$all += array( preg_replace( '~\d+~', '0', strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ) => $file );
		}
		if ( ! $all ) {
			// Only PHP files there. A small file of its own shows whether the folder is open.
			$file = GuardNgin_Site::readonly() ? '' : self::own( $name, 'test' );
			if ( '' === $file ) {
				return null;
			}
			$all  = array( basename( $file ) );
			$mine = $file;
		}
		try {
			$shut = true;
			$end  = GuardNgin_Rules::now() + 20;
			foreach ( $all as $one ) {
				$code = GuardNgin_Rules::now() < $end ? self::code( content_url( $name . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $one ) ) ) ) ) : 0;
				if ( in_array( $code, array( 200, 206 ), true ) ) {
					// Some websites answer 200 for everything. Then this says nothing.
					// A file that is not there is a whole page of WordPress, which can be slow.
					$no = self::code( content_url( $name . '/guardngin-' . strtolower( wp_generate_password( 12, false ) ) . '.txt' ), 20 );
					return $no && ! in_array( $no, array( 200, 206 ), true ) ? true : null;
				}
				$shut = $shut && in_array( $code, array( 401, 403, 404, 410 ), true );
			}
			// A website that refuses the server itself looks like a closed folder, so an open file has to open.
			return $shut && 200 === self::code( includes_url( 'css/dashicons.min.css' ) ) ? false : null;
		} finally {
			$mine && wp_delete_file( $mine );
		}
	}

	/**
	 * Take away a file of own() that is left from a request that was killed. A new one can belong to a request that uses it now.
	 *
	 * @param string $name Name in FOLDERS.
	 */
	private static function sweep( $name ) {
		foreach ( GuardNgin_Sight::glob( self::path( $name ) . '/' . self::PROBE . '*.txt' ) as $was ) {
			$is = GuardNgin_Sight::ask( 'file_get_contents', $was );
			if ( is_string( $is ) && in_array( $is, array( substr( 'test', 0, strlen( $is ) ), substr( self::RULE, 0, strlen( $is ) ) ), true ) && (int) GuardNgin_Sight::ask( 'filemtime', $was ) < time() - 600 ) {
				wp_delete_file( $was );
			}
		}
	}

	/**
	 * A small file of GuardNgin in this folder.
	 *
	 * @param string $name Name in FOLDERS.
	 * @param string $text What is in it: "test", or the rule before it gets its name.
	 * @return string Path. Empty = it could not be written.
	 */
	private static function own( $name, $text ) {
		$file = self::path( $name ) . '/' . self::PROBE . strtolower( wp_generate_password( 12, false ) ) . '.txt';
		if ( ! GuardNgin_Sight::can( 'file_put_contents' ) ) {
			return '';
		}
		if ( strlen( $text ) === GuardNgin_Sight::ask( 'file_put_contents', $file, $text ) ) {
			return $file;
		}
		is_file( $file ) && wp_delete_file( $file ); // The disk is full.
		return '';
	}

	/**
	 * The code of an answer. One byte is enough, and nobody looks at it.
	 *
	 * @param string $url  Address.
	 * @param int    $wait Seconds.
	 * @return int
	 */
	private static function code( $url, $wait = 5 ) {
		// On the command line and in a timer content_url() can say http: then the answer is only a redirect.
		$url = set_url_scheme( $url, (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) );
		return GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), $url ), array( 'redirection' => 0, 'timeout' => $wait, 'limit_response_size' => 1 ) )['code'];
	}

	/**
	 * Close the folders that are open.
	 *
	 * @return array ok, message, old, new, later.
	 */
	public static function close() {
		if ( class_exists( 'GuardNgin_Lock', false ) && ! method_exists( 'GuardNgin_Lock', 'alone' ) ) {
			return self::close_alone(); // In the request that updates GuardNgin itself the lock of the version before is loaded.
		}
		return GuardNgin_Lock::alone(
			static function () {
				return self::close_alone();
			},
			GuardNgin_Lock::busy()
		);
	}

	/** See close(). The caller has the lock of GuardNgin_Lock::alone(). */
	private static function close_alone() {
		$todo = array();
		$dark = false; // lane slow
		foreach ( self::FOLDERS as $name ) {
			$files = self::files( $name );
			$is    = $files && ! self::foreign( $name ) && ! is_file( self::path( $name ) . '/.htaccess' ) ? self::opens( $name, $files ) : false;
			$dark  = $dark || null === $is;
			if ( $is ) {
				$todo[] = $name;
			}
		}
		if ( ! $todo ) {
			return array( 'ok' => false, 'message' => 'No folder with copies of All-In-One Security is open now, or the website gave no clear answer. Nothing was changed.', 'later' => true ) + ( $dark ? array( 'unsure' => true ) : array() );
		}
		if ( ! GuardNgin_Fixes::note( array(), array( 'folders' => $todo ) ) ) {
			return array( 'ok' => false, 'message' => 'GuardNgin could not write down what it does, so nothing was changed.', 'later' => true );
		}
		return self::finish( array(), array( 'folders' => $todo ), false );
	}

	/**
	 * Close these folders and test it. Also when PHP was killed in the middle of it.
	 *
	 * @param array $old  Not used.
	 * @param array $new  Folders.
	 * @param bool  $back The test breaks off every time: only take the rule out again.
	 * @return array ok, message, old, new, later.
	 */
	public static function finish( $old, $new, $back ) {
		if ( class_exists( 'GuardNgin_Lock', false ) && ! method_exists( 'GuardNgin_Lock', 'alone' ) ) {
			return self::finish_alone( $old, $new, $back ); // In the request that updates GuardNgin itself the lock of the version before is loaded.
		}
		return GuardNgin_Lock::alone(
			static function () use ( $old, $new, $back ) {
				return self::finish_alone( $old, $new, $back );
			},
			GuardNgin_Lock::busy_test()
		);
	}

	/** See finish(). The caller has the lock of GuardNgin_Lock::alone(). */
	private static function finish_alone( $old, $new, $back ) {
		$in   = array();
		$out  = array();
		$wait = false;
		$no   = false;
		foreach ( array_intersect( self::FOLDERS, (array) $new['folders'] ) as $name ) {
			$is  = null;
			$put = false;
			$end = GuardNgin_Rules::now() + min( self::WAIT, max( 0, GuardNgin_Job::left() - self::ROOM ) );
			while ( ! $back && self::write( $name ) ) {
				$put = true;
				$is = self::opens( $name, self::files( $name ) );
				if ( false === $is || GuardNgin_Rules::now() >= $end ) {
					break;
				}
				GuardNgin_Rules::pause( 1 );
			}
			if ( false === $is ) {
				$in[] = $name;
			} else {
				$out[] = $name;
				$no    = $no || ! $back && ! $put;
				$wait  = $wait || null === $is && ( $put || $back );
				self::open( array( $name ) );
			}
		}
		$say  = $in ? 'Nobody can open the copies of All-In-One Security from outside any more: wp-content/' . implode( ', wp-content/', $in ) . '. Tested on the website. No file was deleted.' : '';
		$say .= $out ? ' Not closed: wp-content/' . implode( ', wp-content/', $out ) . '. ' . ( $no ? 'GuardNgin could not put its rule there.' : ( $wait ? 'The website gave no clear answer.' : 'The server still gives the files out with the rule, so it was taken out again. Ask the hosting company to close this folder for visitors.' ) ) : '';
		if ( $in ) {
			// The point about the copy of wp-config.php looks at the same folder.
			foreach ( call_user_func( array( GuardNgin_Runner::load( 'security' ), 'config_copy' ) ) as $item ) {
				GuardNgin_Results::replace( 'security', $item );
			}
		}
		return array( 'ok' => (bool) $in, 'message' => trim( $say ) ) + ( $in ? array( 'old' => array(), 'new' => array( 'folders' => $in ) ) : array() ) + ( $wait ? array( 'later' => true, 'unsure' => true /* lane slow */ ) : array() );
	}

	/**
	 * Write the rule. Never over a file that somebody else made, also not over an empty one.
	 *
	 * @param string $name Name in FOLDERS.
	 * @return bool Is it there now?
	 */
	private static function write( $name ) {
		$file = self::path( $name ) . '/.htaccess';
		clearstatcache( true, $file );
		if ( ! is_file( $file ) ) {
			// Whole under another name first. So it is there completely or not at all, also when PHP is killed.
			$own = self::own( $name, self::RULE );
			if ( '' !== $own && ( is_file( $file ) || ! GuardNgin_Sight::ask( 'rename', $own, $file ) ) ) {
				wp_delete_file( $own );
			}
			clearstatcache( true, $file );
		}
		return is_file( $file ) && self::RULE === GuardNgin_Sight::text( $file );
	}

	/**
	 * Undo: take the own file out again. Only when it is word for word the own one.
	 *
	 * @param array $names Folders.
	 * @return array ok, message.
	 */
	public static function open( $names ) {
		if ( class_exists( 'GuardNgin_Lock', false ) && ! method_exists( 'GuardNgin_Lock', 'alone' ) ) {
			return self::open_alone( $names ); // In the request that updates GuardNgin itself the lock of the version before is loaded.
		}
		return GuardNgin_Lock::alone(
			static function () use ( $names ) {
				return self::open_alone( $names );
			},
			GuardNgin_Lock::busy_undo()
		);
	}

	/** See open(). The caller has the lock of GuardNgin_Lock::alone(). */
	private static function open_alone( $names ) {
		$left = array();
		foreach ( array_intersect( self::FOLDERS, (array) $names ) as $name ) {
			$file = self::path( $name ) . '/.htaccess';
			if ( is_file( $file ) && self::RULE === GuardNgin_Sight::text( $file ) ) {
				wp_delete_file( $file );
				clearstatcache( true, $file );
				if ( is_file( $file ) ) {
					$left[] = $name;
				}
			}
		}
		return $left ? array( 'ok' => false, 'message' => 'The file .htaccess could not be taken out: wp-content/' . implode( ', wp-content/', $left ) . '.' ) : array( 'ok' => true, 'message' => 'The rule is taken out again. The folder is as before.' );
	}
}
