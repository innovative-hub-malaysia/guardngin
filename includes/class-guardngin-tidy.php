<?php
/**
 * Housekeeping that GuardNgin does by itself: close the folders with files that visitors sent, empty the download folder
 * of WP-CLI, and change tables of the old type MyISAM to InnoDB.
 *
 * Nothing of a visitor or a client is deleted here, and no file that a visitor sent is ever opened.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-backup-known.php';

/**
 * Class GuardNgin_Tidy
 */
class GuardNgin_Tidy {

	/** Option: folder => sum of the .htaccess that was tested (none = closed without one), and when. Another file is another test. */
	const CLOSED = 'guardngin_closed';

	/** Option: table => why it stays MyISAM, and when that was. */
	const STAYS = 'guardngin_myisam';

	/**
	 * Folders in uploads where form plugins keep the files of visitors, and the plugins that work with them. As long as one
	 * of these is installed, its screens and the links in its emails may need the folder: then a person decides.
	 */
	const FOLDERS = array(
		'advanced-cf7-upload' => array( 'advanced-cf7-db' ),
		'cfdb7_uploads'       => array( 'contact-form-cfdb7' ),
		'wpcf7-submissions'   => array( 'contact-form-submissions' ),
		'gravity_forms'       => array( 'gravityforms' ),
		'wpforms'             => array( 'wpforms' ),
		'elementor/forms'     => array( 'elementor-pro', 'pro-elements' ),
	);

	/** The file that closes a folder. The old and the new way to write it, each for the servers that know it. */
	const DENY = "# GuardNgin: files that visitors sent. Nobody may open them from outside.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";

	/** Start of the name of a test file. It holds a random word, and is there for some seconds. */
	const PROBE = 'guardngin-test-';

	/** So many seconds a server may need until it follows a new file. */
	const WAIT = 12;

	/** After so many seconds no other folder is started, it waits for the next night. */
	const START = 8;

	/** So many seconds one folder may take. */
	const LIMIT = 22;

	/** More subfolders with an own .htaccess than this are not tested one by one: then a person looks. */
	const PLACES = 6;

	/** A larger table is changed by a person at a quiet hour: the website waits for it as long as it takes. */
	const LARGE = 25 * MB_IN_BYTES;

	/** So many seconds for the tables of one night. */
	const NIGHT = 10;

	/** lane missing: the tables of GuardNgin itself. There is never a point about them. */
	const OWN = array( 'guardngin_redirects', 'guardngin_missed', 'guardngin_copy', /* lane activity */ 'guardngin_activity' );

	/** Files of a test that is running. They go when PHP stops. @var array */
	private static $open = array();

	/** The .htaccess that this request has written and not proven yet. It goes when PHP stops. @var string */
	private static $rule = '';

	// ---------------------------------------------------------------- Files of visitors.

	/**
	 * The path of such a folder.
	 *
	 * @param string $name Name in FOLDERS.
	 * @return string
	 */
	public static function path( $name ) {
		return WP_CONTENT_DIR . '/uploads/' . $name;
	}

	/**
	 * Is a file in such a folder one of GuardNgin, WordPress or the plugin, and not one of a visitor?
	 *
	 * @param string $name File name.
	 * @return bool
	 */
	public static function is_ours( $name ) {
		// The last one: PHP was killed while the .htaccess was written.
		return in_array( $name, array( 'index.php', 'index.html', '.htaccess' ), true ) || 0 === strpos( $name, self::PROBE ) || 1 === preg_match( '~^\.htaccess\.[0-9a-f]{12}\.gn-tmp$~D', $name );
	}

	/**
	 * Is it known that nobody can open this folder? Only after a test, and only while the file is the same.
	 *
	 * @param string $name Name in FOLDERS.
	 * @return bool
	 */
	public static function is_closed( $name ) {
		$known = get_option( self::CLOSED );
		return is_array( $known ) && isset( $known[ $name ]['sum'] ) && self::sum( $name ) === $known[ $name ]['sum'] && $known[ $name ]['time'] > time() - 30 * DAY_IN_SECONDS;
	}

	/**
	 * Sum of the .htaccess in a folder.
	 *
	 * @param string $name Name in FOLDERS.
	 * @return string
	 */
	private static function sum( $name ) {
		$sum = GuardNgin_Sight::sum( self::path( $name ) . '/.htaccess' );
		return false === $sum ? 'none' : (string) $sum;
	}

	/**
	 * Ask the website again whether a closed folder is still closed: it may have moved to a server that does not read
	 * .htaccess. For the weekly check. Without a clear answer the last one counts, for 30 days.
	 *
	 * @param string $name Name in FOLDERS.
	 */
	public static function ask_again( $name ) {
		if ( class_exists( 'GuardNgin_Lock', false ) && ! method_exists( 'GuardNgin_Lock', 'alone' ) ) {
			return self::ask_again_alone( $name ); // In the request that updates GuardNgin itself the lock of the version before is loaded.
		}
		return GuardNgin_Lock::alone(
			static function () use ( $name ) {
				return self::ask_again_alone( $name );
			},
			null
		);
	}

	/** See ask_again(). The caller has the lock of GuardNgin_Lock::alone(). */
	private static function ask_again_alone( $name ) {
		$known = get_option( self::CLOSED );
		if ( ! self::is_closed( $name ) || $known[ $name ]['time'] > time() - 5 * DAY_IN_SECONDS || GuardNgin_Site::readonly() ) {
			return;
		}
		$is = self::with_files(
			$name,
			static function ( $ask ) {
				return $ask();
			}
		);
		if ( is_bool( $is ) ) {
			self::know( $name, $is ? '' : self::sum( $name ) );
		}
	}

	/**
	 * Is a plugin that works with this folder still installed? Also when it is switched off, or its folder has a longer name.
	 *
	 * @param string $name Name in FOLDERS.
	 * @return bool
	 */
	public static function in_use( $name ) {
		foreach ( self::FOLDERS[ $name ] as $plugin ) {
			if ( GuardNgin_Sight::glob( WP_PLUGIN_DIR . '/' . $plugin . '*' ) ) {
				return true;
			}
		}
		// When nobody can look, the folder stays open: closing it can break the plugin.
		return GuardNgin_Sight::dark( WP_PLUGIN_DIR );
	}

	/**
	 * Close the folders whose plugin is gone. Each one is tested on the website.
	 *
	 * @param float $seconds After these no other folder is started.
	 * @return array ok, message, old, new.
	 */
	public static function close( $seconds = self::START ) {
		if ( class_exists( 'GuardNgin_Lock', false ) && ! method_exists( 'GuardNgin_Lock', 'alone' ) ) {
			return self::close_alone( $seconds ); // In the request that updates GuardNgin itself the lock of the version before is loaded.
		}
		return GuardNgin_Lock::alone(
			static function () use ( $seconds ) {
				return self::close_alone( $seconds );
			},
			GuardNgin_Lock::busy()
		);
	}

	/** See close(). The caller has the lock of GuardNgin_Lock::alone(). */
	private static function close_alone( $seconds ) {
		$done = array();
		$no   = array();
		$wait = array();
		$rest = 0;
		$end  = 0;
		foreach ( array_keys( self::FOLDERS ) as $name ) {
			if ( ! is_dir( self::path( $name ) ) || is_link( self::path( $name ) ) || self::is_closed( $name ) || self::in_use( $name ) ) {
				continue;
			}
			if ( $end && GuardNgin_Rules::now() >= $end ) {
				++$rest;
				continue;
			}
			$end = $end ? $end : GuardNgin_Rules::now() + $seconds;
			if ( ! GuardNgin_Fixes::note( array(), array( 'folders' => array_merge( array_keys( array_filter( $done ) ), array( $name ) ) ) ) ) {
				$wait[] = 'uploads/' . $name . ': GuardNgin could not write down what it does.';
				continue;
			}
			$r = self::close_one( $name );
			if ( '' === $r['why'] ) {
				$done[ $name ] = $r['new'];
			} elseif ( $r['unsure'] ) {
				$wait[] = 'uploads/' . $name . ': ' . $r['why'];
			} else {
				$no[] = 'uploads/' . $name . ': ' . $r['why'];
			}
		}
		$say = array();
		if ( ! $done && ! $no && ! $wait ) {
			// Closed folders are only remembered. Before anybody says that nothing is to do, they are asked again.
			$still = self::still( $end ? $end : GuardNgin_Rules::now() + $seconds );
			if ( $still['open'] ) {
				return self::close( $seconds );
			}
			if ( $still['closed'] ) {
				$say[] = 'Nobody can open the files of visitors from outside: uploads/' . implode( ', uploads/', $still['closed'] ) . '. Tested on the website just now. Nothing was changed.';
			}
			$wait = $still['wait'];
			$rest += $still['rest'];
			if ( ! $wait && ! $rest && $say ) {
				return array( 'ok' => true, 'message' => $say[0] );
			}
		}
		if ( $done ) {
			$say[] = 'Nobody can open the files of visitors from outside any more: uploads/' . implode( ', uploads/', array_keys( $done ) ) . '. Tested on the website. No file was deleted.';
		}
		if ( $no || $wait ) {
			$say[] = 'Not closed: ' . implode( ' ', array_merge( $no, $wait ) );
		}
		if ( $rest ) {
			$say[] = 'Folders for the next time: ' . $rest . '.';
		}
		$new = array_keys( array_filter( $done ) );
		$out = array( 'ok' => (bool) $done, 'message' => $say ? implode( ' ', $say ) : 'There is no folder to close.' );
		if ( $new ) {
			$out += array( 'old' => array(), 'new' => array( 'folders' => $new ) );
		}
		if ( ! $done && ( $wait || $rest ) ) {
			// Tried again in some days. One line in History is enough when the website never answers itself.
			$out += array( 'later' => true ) + ( $no ? array() : array( 'unsure' => true ) );
		}
		return $out;
	}

	/**
	 * Ask the website about the folders that are remembered as closed.
	 *
	 * @param float $end After this time no other folder is asked.
	 * @return array closed = names, open = names (forgotten now), wait = texts, rest = number of the ones without a question.
	 */
	private static function still( $end ) {
		$out = array( 'closed' => array(), 'open' => array(), 'wait' => array(), 'rest' => 0 );
		foreach ( array_keys( self::FOLDERS ) as $name ) {
			if ( ! is_dir( self::path( $name ) ) || is_link( self::path( $name ) ) || ! self::is_closed( $name ) || self::in_use( $name ) ) {
				continue;
			}
			if ( GuardNgin_Rules::now() >= $end ) {
				++$out['rest'];
				continue;
			}
			$is = self::with_files(
				$name,
				static function ( $ask ) {
					return $ask();
				}
			);
			if ( is_bool( $is ) ) {
				self::know( $name, $is ? '' : self::sum( $name ) );
				$out[ $is ? 'open' : 'closed' ][] = $name;
			} else {
				$out['wait'][] = 'uploads/' . $name . ': ' . ( $is ? $is['why'] : 'the website gave no clear answer whether it is still closed.' );
			}
		}
		return $out;
	}

	/**
	 * PHP was killed while folders were closed: test the last one again. The others were tested before that.
	 *
	 * @param array $old  Not used.
	 * @param array $new  Folders.
	 * @param bool  $back The test breaks off every time: only take out the rule that was not tested.
	 * @return array ok, message, old, new, later.
	 */
	public static function finish_folders( $old, $new, $back ) {
		if ( class_exists( 'GuardNgin_Lock', false ) && ! method_exists( 'GuardNgin_Lock', 'alone' ) ) {
			return self::finish_folders_alone( $old, $new, $back ); // In the request that updates GuardNgin itself the lock of the version before is loaded.
		}
		return GuardNgin_Lock::alone(
			static function () use ( $old, $new, $back ) {
				return self::finish_folders_alone( $old, $new, $back );
			},
			GuardNgin_Lock::busy_test()
		);
	}

	/** See finish_folders(). The caller has the lock of GuardNgin_Lock::alone(). */
	private static function finish_folders_alone( $old, $new, $back ) {
		$in  = array();
		$out = array();
		foreach ( array_intersect( (array) $new['folders'], array_keys( self::FOLDERS ) ) as $name ) {
			$file = self::path( $name ) . '/.htaccess';
			if ( ! self::is_closed( $name ) && ( $back || '' !== self::close_one( $name )['why'] ) ) {
				self::open( array( $name ) );
				$out[] = $name;
			} elseif ( is_file( $file ) && self::DENY === file_get_contents( $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$in[] = $name;
			}
		}
		$say  = $in ? 'Nobody can open the files of visitors from outside any more: uploads/' . implode( ', uploads/', $in ) . '. Tested on the website. No file was deleted.' : '';
		$say .= $out ? ' Not closed: uploads/' . implode( ', uploads/', $out ) . '. The test did not show that the rule works there, so it was taken out again.' : '';
		return array( 'ok' => ! $out || $in, 'message' => $say ? trim( $say ) : 'The test before that has shown that the folder is closed. Nothing was changed.' ) + ( $in ? array( 'old' => array(), 'new' => array( 'folders' => $in ) ) : array() ) + ( $out ? array( 'later' => true ) : array() );
	}

	/**
	 * Close one folder.
	 *
	 * @param string $name Name in FOLDERS.
	 * @return array why (empty = closed), new (a file was written), unsure (no answer, so it is tried again).
	 */
	private static function close_one( $name ) {
		$file = self::path( $name ) . '/.htaccess';
		$say  = static function ( $why, $unsure = false, $new = false ) {
			return array( 'why' => $why, 'new' => $new, 'unsure' => $unsure );
		};
		static $ready = false;
		if ( ! $ready ) {
			$ready = true;
			register_shutdown_function( array( __CLASS__, 'take_back' ) );
		}
		$test = static function ( $ask ) use ( $name, $file, $say ) {
			$had  = is_file( $file );
			$mine = $had && self::DENY === file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$is   = $ask();
			if ( false === $is ) {
				self::know( $name, self::sum( $name ) );
				return $say( '', false, $mine );
			}
			if ( null === $is ) {
				// An own rule from before stays: it worked when it was tested, and the files of visitors are behind it.
				return $say( $mine ? 'the rule is there, but the website gave no clear answer whether it still works.' : 'the website gave no clear answer.', true );
			}
			if ( $had && ! $mine ) {
				return $say( 'there is a .htaccess of somebody else, and it does not close the folder. GuardNgin does not change it.' );
			}
			if ( ! $mine ) {
				// Until it is proven, the file goes when PHP stops.
				self::$rule = $file;
			}
			// Another request can have written one while the website was asked, perhaps with the same words: that one is not ours to take away.
			if ( ! $mine && ( null !== GuardNgin_Htaccess::read( $file ) || ! GuardNgin_Htaccess::put( $file, self::DENY, null ) ) ) {
				self::$rule = '';
				return $say( 'WordPress may not write there.' );
			}
			$end = GuardNgin_Rules::now() + self::WAIT;
			do {
				$is = $ask();
				if ( false === $is ) {
					self::$rule = '';
					self::know( $name, self::sum( $name ) );
					return $say( '', false, true );
				}
				GuardNgin_Rules::pause( 1 );
			} while ( GuardNgin_Rules::now() < $end );
			if ( null === $is ) {
				return $say( $mine ? 'the rule is there, but the website gave no clear answer whether it still works.' : 'with the new rule the website gave no clear answer, so it was taken out again.', true );
			}
			self::$rule = $file;
			return $say( 'the website still gives the files out with the rule, so it was taken out again. Ask the hosting company to close the folder.' );
		};
		try {
			$r = self::with_files( $name, $test );
		} finally {
			self::take_back();
		}
		return $r ? $r : $say( 'WordPress may not write there.' );
	}

	/**
	 * Take the .htaccess away that this request has written and that was not proven.
	 */
	public static function take_back() {
		$file       = self::$rule;
		self::$rule = '';
		'' === $file || self::out( $file );
	}

	/**
	 * Put test files where they are needed, do something with them, and take them away again: in the folder, in its
	 * subfolders with an own .htaccess (that one can open what the folder closes), and one beside the folder, which has to
	 * open. Without the last one a website that refuses the server itself would look like a closed folder.
	 *
	 * @param string   $name Name in FOLDERS.
	 * @param callable $do   Gets a function that asks the website once: true = a file opens, false = all are closed, null =
	 *                       it cannot be said.
	 * @return mixed What $do gives back. Null when the files cannot be written.
	 */
	private static function with_files( $name, $do ) {
		$dir    = self::path( $name );
		$places = self::places( $dir );
		if ( null === $places ) {
			return array( 'why' => 'many of its subfolders have an own .htaccess. Ask the hosting company to close the folder.', 'new' => false, 'unsure' => false );
		}
		static $ready = false;
		if ( ! $ready ) {
			$ready = true;
			register_shutdown_function( array( __CLASS__, 'clear' ) );
		}
		// As most files of visitors: some rules are only for one ending.
		$file = self::PROBE . strtolower( wp_generate_password( 12, false ) ) . '.pdf';
		$word = strtolower( wp_generate_password( 20, false ) );
		$all  = array( $file );
		foreach ( $places as $place ) {
			$all[] = $name . $place . '/' . $file;
		}
		try {
			foreach ( $all as $one ) {
				foreach ( (array) glob( dirname( self::path( $one ) ) . '/' . self::PROBE . '*' ) as $old ) {
					// PHP was killed during an earlier test.
					wp_delete_file( $old );
				}
			}
			foreach ( $all as $one ) {
				self::$open[] = self::path( $one );
				if ( strlen( $word ) !== @file_put_contents( self::path( $one ), $word ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
					return null;
				}
			}
			$stop = GuardNgin_Rules::now() + self::LIMIT;
			return $do(
				static function () use ( $all, $word, $stop ) {
					foreach ( array_slice( $all, 1 ) as $one ) {
						$is = GuardNgin_Rules::now() < $stop ? self::opens( $one, $word ) : null;
						if ( false !== $is ) {
							return $is;
						}
					}
					return self::opens( $all[0], $word ) ? false : null;
				}
			);
		} finally {
			self::clear();
		}
	}

	/**
	 * Take away the files of a test that was not finished.
	 */
	public static function clear() {
		foreach ( self::$open as $file ) {
			is_file( $file ) && wp_delete_file( $file );
			clearstatcache( true, $file );
		}
		self::$open = array();
	}

	/**
	 * Take the own .htaccess away. One that somebody else has written in the meantime stays.
	 *
	 * @param string $file Path.
	 * @return bool Is there none now?
	 */
	private static function out( $file ) {
		$is = GuardNgin_Htaccess::read( $file );
		return null === $is || ( self::DENY === $is && GuardNgin_Htaccess::put( $file, null, $is ) );
	}

	/**
	 * The folder itself and its subfolders that have an own .htaccess.
	 *
	 * @param string $dir Folder.
	 * @return array|null Path from the folder, the first one is empty. Null = too many.
	 */
	private static function places( $dir ) {
		$out = array( '' );
		try {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD ) as $f ) {
				$sub = substr( wp_normalize_path( $f->getPath() ), strlen( wp_normalize_path( $dir ) ) );
				if ( '.htaccess' === $f->getFilename() && $sub ) {
					$out[] = $sub;
				}
				if ( count( $out ) > self::PLACES ) {
					return null;
				}
			}
		} catch ( Exception $e ) {
			return null;
		}
		return $out;
	}

	/**
	 * Can a visitor open a test file? A file of a visitor is never asked for.
	 *
	 * @param string $file Test file, from uploads on.
	 * @param string $word What is in it.
	 * @return bool|null False = refused, or "not found", as some servers say instead: the file is there, and the one beside
	 *                   the folder has to open. Null when it cannot be said: no answer, or an error of the server.
	 */
	private static function opens( $file, $word ) {
		$r = GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), content_url( 'uploads/' . implode( '/', array_map( 'rawurlencode', explode( '/', $file ) ) ) ) ), array( 'timeout' => 5, 'redirection' => 1 ) );
		if ( false !== strpos( $r['body'], $word ) ) {
			return true;
		}
		return in_array( $r['code'], array( 401, 403, 404, 410 ), true ) ? false : null;
	}

	/**
	 * Remember that a folder was tested and is closed, or forget it.
	 *
	 * @param string $name Name in FOLDERS.
	 * @param string $sum  Sum of its .htaccess, none = the server closes it without one, empty = forget.
	 */
	private static function know( $name, $sum ) {
		$known = get_option( self::CLOSED );
		$known = is_array( $known ) ? $known : array();
		unset( $known[ $name ] );
		if ( $sum ) {
			$known[ $name ] = array( 'sum' => $sum, 'time' => time() );
		}
		update_option( self::CLOSED, $known, false );
	}

	/**
	 * Undo: take the own file out again.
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
		foreach ( array_intersect( (array) $names, array_keys( self::FOLDERS ) ) as $name ) {
			if ( self::out( self::path( $name ) . '/.htaccess' ) ) {
				self::know( $name, '' );
			} else {
				$left[] = 'uploads/' . $name;
			}
		}
		return $left
			? array( 'ok' => false, 'message' => 'The .htaccess was changed since, or it cannot be deleted: ' . implode( ', ', $left ) . '. It stays.' )
			: array( 'ok' => true, 'message' => 'The rule is out. Everybody who knows the address of such a file can open it again.' );
	}

	// ---------------------------------------------------------------- Downloads of WP-CLI.

	/**
	 * The home folder of the account, next to the public folder. Often not readable.
	 *
	 * @return string Empty when it is not known.
	 */
	public static function home() {
		foreach ( array( (string) getenv( 'HOME' ), dirname( untrailingslashit( ABSPATH ) ), dirname( ABSPATH, 2 ) ) as $dir ) {
			if ( $dir && '/' !== $dir && 0 === strpos( wp_normalize_path( ABSPATH ), trailingslashit( wp_normalize_path( $dir ) ) ) && @is_readable( $dir . '/public_html' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				return $dir;
			}
		}
		return '';
	}

	/**
	 * Old downloads of WP-CLI: copies of plugins and WordPress that it loads again when it needs them. Not those of today,
	 * a command can still be running.
	 * Packages of GuardNgin and Form Vault go after an hour: each update of them leaves one, and they can be loaded again at any time.
	 *
	 * @param string|null $home Home folder. Null = look for it.
	 * @param int|null    $now  Time.
	 * @return array Path => size.
	 */
	public static function downloads( $home = null, $now = null ) {
		$home = null === $home ? self::home() : $home;
		$now  = null === $now ? time() : $now;
		$dir  = $home . '/.wp-cli/cache';
		if ( ! $home || is_link( $home . '/.wp-cli' ) || is_link( $dir ) || ! @is_readable( $dir ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return array();
		}
		$out = array();
		try {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD ) as $f ) {
				if ( $f->isFile() && ! $f->isLink() && max( $f->getMTime(), $f->getCTime() ) < $now - ( preg_match( '~^(?:guardngin|(?:divi-)?form-vault)[-.].*\.zip$~Di', $f->getFilename() ) ? HOUR_IN_SECONDS : DAY_IN_SECONDS ) ) {
					$out[ $f->getPathname() ] = $f->getSize();
				}
				if ( count( $out ) >= 2000 ) {
					break;
				}
			}
		} catch ( Exception $e ) {
			return $out;
		}
		return $out;
	}

	/**
	 * Delete them.
	 *
	 * @param string|null $home Home folder. Null = look for it.
	 * @param int|null    $now  Time.
	 * @return array ok, message.
	 */
	public static function drop_downloads( $home = null, $now = null ) {
		$n    = 0;
		$size = 0;
		$list = self::downloads( $home, $now );
		if ( ! $list ) {
			return array( 'ok' => false, 'message' => 'GuardNgin found no old downloads in the home folder. Nothing was deleted.', 'later' => true );
		}
		foreach ( $list as $file => $s ) {
			wp_delete_file( $file );
			clearstatcache( true, $file );
			if ( ! file_exists( $file ) ) {
				++$n;
				$size += $s;
			}
		}
		return array( 'ok' => (bool) $n, 'message' => $n ? 'Deleted ' . $n . ( 1 === $n ? ' old download' : ' old downloads' ) . ' in the home folder, ' . GuardNgin_Tools::mb( $size ) . ( 1 === $n ? '. It was an old copy of a plugin or of WordPress.' : '. They were old copies of plugins and WordPress.' ) : 'No file could be deleted. Another user of the server may own them.' );
	}

	// ---------------------------------------------------------------- Tables.

	/**
	 * lane missing: the tables of GuardNgin itself that an earlier version made with the old type get the new one, without a word. In a
	 * network also those of the other websites.
	 */
	public static function own() {
		global $wpdb;
		$old = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%guardngin%' ) ) as $r ) {
			if ( 'MyISAM' === $r->Engine && self::is_own( $r->Name ) && (int) $r->Data_length + (int) $r->Index_length <= self::LARGE ) {
				$old[] = $r->Name;
			}
		}
		if ( $old && GuardNgin_Tools::has_innodb() ) {
			self::turn( $old, 'InnoDB', self::NIGHT, false );
		}
	}

	/**
	 * Is this a table of GuardNgin?
	 *
	 * @param string $table Full name.
	 * @return bool
	 */
	public static function is_own( $table ) {
		return 1 === preg_match( '~^' . preg_quote( $GLOBALS['wpdb']->base_prefix, '~' ) . '(\d+_)?(' . implode( '|', self::OWN ) . ')$~iD', $table );
	}

	/**
	 * Tables of the old type MyISAM, and which of them GuardNgin changes. Not its own ones, see own().
	 *
	 * @param array|null $status Rows of SHOW TABLE STATUS, when they are known already.
	 * @return array change = names, smallest first. stay = name => why.
	 */
	public static function tables( $status = null ) {
		global $wpdb;
		$status = null === $status ? (array) $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ) ) : $status;
		$old    = array();
		$all    = array();
		foreach ( $status as $r ) {
			$all[] = $r->Name;
			if ( 'MyISAM' === $r->Engine && ! self::is_own( $r->Name ) ) {
				$old[ $r->Name ] = (int) $r->Data_length + (int) $r->Index_length;
			}
		}
		if ( ! $old ) {
			return array( 'change' => array(), 'stay' => array() );
		}
		asort( $old );
		$can   = GuardNgin_Tools::has_innodb();
		$text  = (array) $wpdb->get_col( "SELECT DISTINCT TABLE_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_TYPE = 'FULLTEXT'" );
		$ask   = (bool) $wpdb->last_error;
		$known = get_option( self::STAYS );
		$out   = array( 'change' => array(), 'stay' => array() );
		foreach ( $old as $name => $size ) {
			if ( ! $can ) {
				$why = 'this server has no InnoDB';
			} elseif ( $ask ) {
				$why = 'the database did not say whether it has a full-text search';
			} elseif ( in_array( $name, $text, true ) ) {
				$why = 'it has a full-text search, and that finds other things with InnoDB';
			} elseif ( $size > self::LARGE ) {
				$why = 'it is large (' . GuardNgin_Tools::mb( $size ) . ')';
			} elseif ( self::of_another_website( $name, $all ) ) {
				$why = 'it belongs to another website in the same database';
			} elseif ( isset( $known[ $name ]['time'] ) && $known[ $name ]['time'] > time() - 30 * DAY_IN_SECONDS ) {
				$why = $known[ $name ]['why'];
			} else {
				$out['change'][] = $name;
				continue;
			}
			$out['stay'][ $name ] = $why;
		}
		return $out;
	}

	/**
	 * Does this table belong to a second WordPress, whose tables start with the same letters? Such as wp_ and wp_shop_.
	 *
	 * @param string $table Name.
	 * @param array  $all   All names.
	 * @return bool
	 */
	private static function of_another_website( $table, $all ) {
		global $wpdb;
		foreach ( $all as $name ) {
			$start = preg_match( '~^(.+_)users$~i', $name, $m ) ? $m[1] : '';
			if ( $start && $start !== $wpdb->base_prefix && 0 === strpos( $table, $start ) && in_array( $start . 'options', $all, true ) && in_array( $start . 'usermeta', $all, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Change tables to InnoDB, as many as fit into the time. The database writes a new table beside the old one and swaps
	 * them at the end: when it stops half-way, the old one is still there.
	 *
	 * @param int|null $backup Time of the last complete backup. Null = look for it.
	 * @return array ok, message, old, new.
	 */
	public static function to_innodb( $backup = null ) {
		if ( null === $backup ) {
			$backup = GuardNgin_Backup_Known::last_complete();
		}
		if ( $backup < time() - 40 * DAY_IN_SECONDS ) {
			return array( 'ok' => false, 'message' => 'No complete backup of the last 40 days, so no table was changed.', 'later' => true );
		}
		$list = self::tables()['change'];
		if ( ! $list ) {
			return array( 'ok' => false, 'message' => 'GuardNgin found no table of the old type that it can change. Nothing was changed.', 'later' => true );
		}
		$r = self::turn( $list, 'InnoDB', self::NIGHT );
		if ( $r['failed'] ) {
			$known = get_option( self::STAYS );
			$known = is_array( $known ) ? $known : array();
			foreach ( $r['failed'] as $name => $why ) {
				$known[ $name ] = array( 'time' => time(), 'why' => 'the database said no: ' . $why );
			}
			update_option( self::STAYS, $known, false );
		}
		$left = count( $list ) - count( $r['done'] ) - count( $r['failed'] );
		$say  = $r['done'] ? 'Tables changed to InnoDB: ' . count( $r['done'] ) . '.' : 'No table was changed.';
		$say .= $r['failed'] ? ' Not possible: ' . GuardNgin_Tools::join( array_keys( $r['failed'] ), 5 ) . '. They work as before.' : '';
		$say .= $left > 0 ? ' The other ' . $left . ' follow in the next nights.' : '';
		return array( 'ok' => (bool) $r['done'], 'message' => $say ) + ( $r['done'] ? array( 'old' => array(), 'new' => array( 'tables' => $r['done'] ) ) : array( 'later' => true ) );
	}

	/**
	 * PHP was killed while tables were changed: which of them are new now? A half table does not exist.
	 *
	 * @param array $old Not used.
	 * @param array $new Tables.
	 * @return array ok, message, old, new, later.
	 */
	public static function finish_tables( $old, $new ) {
		global $wpdb;
		$done = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ) ) as $row ) {
			if ( 'InnoDB' === $row->Engine && in_array( $row->Name, (array) $new['tables'], true ) ) {
				$done[] = $row->Name;
			}
		}
		return $done
			? array( 'ok' => true, 'message' => 'Tables changed to InnoDB: ' . count( $done ) . '.', 'old' => array(), 'new' => array( 'tables' => $done ) )
			: array( 'ok' => false, 'message' => 'No table was changed.', 'later' => true );
	}

	/**
	 * Undo: change them back.
	 *
	 * @param array $names Tables.
	 * @return array ok, message.
	 */
	public static function to_myisam( $names ) {
		global $wpdb;
		$list = array();
		$gone = array_combine( (array) $names, (array) $names );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ) );
		if ( ! $rows ) {
			return array( 'ok' => false, 'message' => 'The database gave no list of its tables. Nothing was changed.' );
		}
		foreach ( $rows as $row ) {
			if ( 'InnoDB' === $row->Engine && isset( $gone[ $row->Name ] ) ) {
				$list[] = $row->Name;
			}
			unset( $gone[ $row->Name ] );
		}
		$say = $gone ? ' Not there any more: ' . GuardNgin_Tools::join( array_values( $gone ), 20 ) . '.' : '';
		if ( $gone && count( $gone ) === count( (array) $names ) ) {
			return array( 'ok' => false, 'message' => 'Nothing was changed.' . $say );
		}
		$r    = self::turn( $list, 'MyISAM', 2 * self::NIGHT );
		$left = count( $list ) - count( $r['done'] );
		return $left
			? array( 'ok' => false, 'message' => 'Changed back: ' . count( $r['done'] ) . '. Still InnoDB: ' . $left . '. Try it again.' . ( $r['failed'] ? ' The database said: ' . current( $r['failed'] ) : '' ) . $say )
			: array( 'ok' => true, 'message' => 'The tables have the old type again.' . $say );
	}

	/**
	 * Give tables another type.
	 *
	 * @param array  $names   Tables, from the database itself.
	 * @param string $type    InnoDB or MyISAM.
	 * @param int    $seconds Start no table after so many seconds.
	 * @param bool   $note    Write each one into the line of History before.
	 * @return array done = names, failed = name => what the database said. A table that was busy is in neither.
	 */
	private static function turn( $names, $type, $seconds, $note = true ) {
		global $wpdb;
		$out  = array( 'done' => array(), 'failed' => array() );
		$end  = GuardNgin_Rules::now() + $seconds;
		$loud = $wpdb->suppress_errors( true );
		// Somebody works with the table for a long time: give up soon. Everybody else would have to wait behind this.
		$wpdb->query( 'SET SESSION lock_wait_timeout = 5' );
		try {
			foreach ( $names as $name ) {
				if ( GuardNgin_Rules::now() >= $end ) {
					break;
				}
				if ( $note && ! GuardNgin_Fixes::note( array(), array( 'tables' => array_merge( $out['done'], array( $name ) ) ) ) ) {
					break;
				}
				$table = '`' . str_replace( '`', '``', $name ) . '`';
				$wpdb->query( "ALTER TABLE $table ENGINE = $type" ); // phpcs:ignore WordPress.DB -- a name from the database, and one of two fixed words.
				$why   = (string) $wpdb->last_error;
				$is    = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $name ) ) );
				if ( $is && $type === $is->Engine ) {
					$out['done'][] = $name;
				} elseif ( ! preg_match( '~lock wait|gone away|lost connection|deadlock~i', $why ) && ( $is || $why ) ) {
					$out['failed'][ $name ] = $why ? mb_substr( $why, 0, 160 ) : 'nothing';
				}
			}
		} finally {
			$wpdb->query( 'SET SESSION lock_wait_timeout = DEFAULT' );
			$wpdb->suppress_errors( $loud );
		}
		return $out;
	}
}
