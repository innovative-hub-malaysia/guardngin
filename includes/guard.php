<?php
/**
 * GuardNgin: the way back while a plugin or theme is updated.
 *
 * During an update a copy of this file is wp-content/fatal-error-handler.php. WordPress reads that file in every request before
 * the maintenance page, before all other files in wp-content and before all plugins. So this works when a plugin, another file in
 * wp-content or GuardNgin itself cannot be loaded, and after PHP was killed.
 *
 * It needs nothing of GuardNgin and nothing of WordPress except add_filter(). Everything about the update is in
 * wp-content/guardngin/update, never in here: PHP can keep an old copy of a PHP file in its memory.
 *
 * The rule: going back is what happens by itself. Only the request that made the update can say that the new version stays. When
 * it does not live any more, or needs too long, the old folder comes back. For that only names of folders are changed, so it works
 * with a full disk too.
 *
 * Files in wp-content/guardngin/update:
 *   lock      The request that makes the update holds it as long as it lives. The system gives it free when PHP is killed.
 *   door      Held for the moment in which the folders change places or the update is closed.
 *   data      Held by the one request that puts the database back.
 *   note      WordPress shows its maintenance page since this time, and our update is about to open.
 *   open.php  An update is open. It holds the names of the folders.
 *   back.php  The old folder is back, the database not yet.
 *   undone.php, done.php  Closed. GuardNgin writes it into History and deletes everything here.
 *   fresh     PHP has forgotten the files of the new version.
 *
 * The same file looks after a plugin or theme that GuardNgin deletes (lane deletions-safe). That takes several requests, and the website
 * stays open: nobody should use the folder any more. So here it is the other way round. Nothing happens by itself, and the folder comes
 * back when a request ends with an error before WordPress is loaded, or when the error names the folder, or after a day. Then wp-cron does not work either,
 * and nobody else could bring it back. Files in wp-content/guardngin/clean, see GuardNgin_Clean_Guard:
 *   away.php  The folder is moved aside, and not deleted yet. It holds the old and the new place.
 *   home.php  This file has brought it back.
 *   fresh     The website does not use the files any more that PHP still had in its memory. Before that, no look at a page counts.
 *   door      Held while the folder changes its place.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'GuardNgin_Guard', false ) ) {
	/**
	 * Class GuardNgin_Guard
	 */
	final class GuardNgin_Guard {

		/** Below wp-content. */
		const FOLDER = '/guardngin/update';

		/** lane deletions-safe: the same for a plugin or theme that is deleted, and before it the name of a file in it that no server runs. */
		const CLEAN = '/guardngin/clean';
		const SHUT  = 'gn-off-';

		/** Seconds for a deletion. Then nobody works on it any more, such as when GuardNgin itself was deleted, and the folder comes back by itself. */
		const STALE = 86400;

		/** First line of a file with data: nobody can read it from outside. */
		const HEAD = "<?php exit; ?>\n";

		/** Seconds until the website opens again when nobody puts the database back. */
		const DATA = 120;

		/** Errors that end a request. */
		const FATAL = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );

		/** This request has to put the database back: what is known about the update. @var array|null */
		public static $data = null;

		/** Locks of this request, by name. @var array */
		private static $held = array();

		/** The update of a test request. @var array */
		private $state;

		/**
		 * For a test request.
		 *
		 * @param array $state Update, or what away() gives.
		 */
		private function __construct( $state ) {
			$this->state = $state;
		}

		/**
		 * The folder with the files of the update.
		 *
		 * @return string
		 */
		public static function folder() {
			return WP_CONTENT_DIR . self::FOLDER;
		}

		/**
		 * Every request, as long as this file is there.
		 *
		 * @return GuardNgin_Guard|null What WordPress uses for fatal errors. Null = its own.
		 */
		public static function start() {
			try {
				$is = self::look();
			} catch ( Throwable $e ) {
				$is = null;
			}
			$away = $is ? null : self::away();
			// Who works on it holds the door. Read again behind it: it can have gone on a moment ago.
			if ( $away && $away['time'] < time() - self::STALE && self::hold( 'clean' ) ) {
				$away = self::away();
				if ( $away && $away['time'] < time() - self::STALE && self::home( $away['id'] ) ) {
					$away = null; // The next request takes this file away, see leave().
				}
				self::release( 'clean' );
			}
			$away && self::unlearn( $away );
			return $away ? new self( $away ) : $is;
		}

		/**
		 * lane deletions-safe: the folders of a plugin or theme that is being deleted.
		 *
		 * @param string $name away or home.
		 * @return array|null id, time, things: list of: where it is, where it was.
		 */
		public static function away( $name = 'away' ) {
			clearstatcache();
			$file = WP_CONTENT_DIR . self::CLEAN . '/' . $name . '.php';
			$text = is_file( $file ) ? (string) @file_get_contents( $file ) : ''; // phpcs:ignore WordPress
			$all  = 0 === strpos( $text, self::HEAD ) ? json_decode( substr( $text, strlen( self::HEAD ) ), true ) : null;
			if ( ! isset( $all['id'], $all['time'], $all['things'] ) || ! is_string( $all['id'] ) || ! preg_match( '~^\w+$~D', $all['id'] ) || ! is_array( $all['things'] ) || ! $all['things'] ) {
				return null;
			}
			foreach ( $all['things'] as $x ) {
				if ( ! isset( $x[0], $x[1] ) || ! is_string( $x[0] ) || ! is_string( $x[1] ) || '' === $x[1] || false !== strpos( $x[0] . $x[1], '..' ) || 0 !== strpos( $x[0], WP_CONTENT_DIR . self::CLEAN . '/old-' . $all['id'] . '-' ) ) {
					return null;
				}
			}
			return $all;
		}

		/**
		 * lane deletions-safe: PHP can go on for a while with files in its memory that are not there any more, and then every page looks
		 * good. The command line has a memory of its own, so a request to the website does it.
		 *
		 * @param array $x See away().
		 */
		private static function unlearn( $x ) {
			$done = WP_CONTENT_DIR . self::CLEAN . '/fresh';
			if ( 'cli' === PHP_SAPI || is_file( $done ) ) {
				return;
			}
			$on   = (bool) ini_get( 'opcache.enable' );
			$sure = ! $on || ( function_exists( 'opcache_invalidate' ) && function_exists( 'opcache_is_script_cached' ) && ! ini_get( 'opcache.restrict_api' ) );
			$time = $x['time'];
			foreach ( $x['things'] as $t ) {
				if ( file_exists( $t[1] ) || ! file_exists( $t[0] ) ) {
					return; // It is moved at this moment, and PHP could learn a file again.
				}
				$time = max( $time, (int) filectime( $t[0] ) );
				$all  = $on && $sure ? ( is_dir( $t[0] ) ? new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $t[0], FilesystemIterator::SKIP_DOTS ) ) : array( $t[0] => 1 ) ) : array();
				foreach ( $all as $path => $file ) {
					$name = basename( $path );
					$name = 0 === strpos( $name, self::SHUT ) ? strtr( substr( $name, strlen( self::SHUT ) ), array( '%25' => '%', '%2E' => '.' ) ) : $name;
					$real = is_dir( $t[0] ) ? $t[1] . substr( dirname( $path ), strlen( $t[0] ) ) . '/' . $name : $t[1];
					if ( '.php' === strtolower( substr( $real, -4 ) ) ) {
						$sure = ( ! @opcache_is_script_cached( $real ) || @opcache_invalidate( $real, true ) ) && $sure; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a hosting company can forbid it, and PHP 7.4 does it only for a file that is there.
					}
				}
			}
			// Else PHP looks by itself again after some seconds, when it looks at all.
			if ( $sure || ( ini_get( 'opcache.validate_timestamps' ) && time() > $time + 2 + (int) ini_get( 'opcache.revalidate_freq' ) ) ) {
				touch( $done );
			}
		}

		/**
		 * lane deletions-safe: a folder that is being deleted comes back. Can be done again when it was killed in the middle.
		 *
		 * @param string $id Deletion.
		 * @return bool Is it at its place?
		 */
		public static function home( $id ) {
			if ( ! self::hold( 'clean', true ) ) {
				return false;
			}
			$x  = self::away();
			$ok = true;
			if ( $x && $id === $x['id'] ) {
				foreach ( $x['things'] as $t ) {
					// Is something else there now? That one stays, and a person hears of it.
					$ok = ( ! file_exists( $t[0] ) || file_exists( $t[1] ) || ( self::names( $t[0] ) && rename( $t[0], $t[1] ) ) ) && $ok;
				}
				$ok = $ok && rename( WP_CONTENT_DIR . self::CLEAN . '/away.php', WP_CONTENT_DIR . self::CLEAN . '/home.php' );
			} else {
				$x  = self::away( 'home' ); // Another request did it a moment ago. Or GuardNgin is ready with the tests, and it goes.
				$ok = $x && $id === $x['id'];
			}
			self::release( 'clean' );
			return $ok;
		}

		/**
		 * lane deletions-safe: the files get their real names again, as GuardNgin_Clean_Files does it.
		 *
		 * @param string $dir Folder, or one file.
		 * @return bool
		 */
		private static function names( $dir ) {
			foreach ( is_dir( $dir ) ? array_diff( (array) scandir( $dir ), array( '.', '..' ) ) : array() as $name ) {
				$name = (string) $name;
				if ( is_dir( $dir . '/' . $name ) ) {
					if ( is_link( $dir . '/' . $name ) || ! self::names( $dir . '/' . $name ) ) {
						return false;
					}
				} elseif ( 0 === strpos( $name, self::SHUT ) ) {
					$real = strtr( substr( $name, strlen( self::SHUT ) ), array( '%25' => '%', '%2E' => '.' ) );
					if ( file_exists( $dir . '/' . $real ) || ! rename( $dir . '/' . $name, $dir . '/' . $real ) ) {
						return false;
					}
				}
			}
			return true;
		}

		/**
		 * lane deletions-safe: end of a request while a plugin or theme is being deleted.
		 */
		private function deleted() {
			$e = error_get_last();
			if ( $e && in_array( $e['type'], self::FATAL, true ) ) {
				$say    = str_replace( '\\', '/', $e['message'] . ' ' . $e['file'] );
				$loaded = function_exists( 'did_action' ) && did_action( 'wp_loaded' ) && ! doing_action( 'wp_loaded' );
				foreach ( $loaded ? $this->state['things'] : array() as $t ) {
					$loaded = $loaded && false === strpos( $say, '/' . basename( dirname( $t[1] ) ) . '/' . basename( $t[1] ) . ( strpos( basename( $t[1] ), '.php' ) ? '' : '/' ) );
				}
				if ( ! $loaded && self::home( $this->state['id'] ) && 'cli' !== PHP_SAPI ) {
					while ( ob_get_level() && @ob_end_clean() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a part of the page that broke.
						continue;
					}
					self::close_door(); // The next request works again.
				}
			}
			if ( class_exists( 'WP_Fatal_Error_Handler' ) ) {
				( new WP_Fatal_Error_Handler() )->handle(); // For everything else WordPress does what it always does.
			}
		}

		/**
		 * See start().
		 *
		 * @return GuardNgin_Guard|null
		 */
		private static function look() {
			$open = self::read( 'open' );
			if ( $open ) {
				$alive = ! self::hold( 'lock' );
				if ( $alive && time() <= $open['until'] ) {
					return self::pass( $open );
				}
				// The request that made the update is gone, or it hangs. Read again: it can have ended a moment ago.
				self::undo( $open['id'] );
			}
			$back = self::read( 'back' );
			if ( $back ) {
				if ( 'cli' !== PHP_SAPI && ! is_file( self::folder() . '/fresh' ) ) {
					self::forget( $back ); // The command line began the way back and was killed. Else this visitor still gets the new version.
				}
				if ( filemtime( self::file( 'back' ) ) < time() - self::DATA ) {
					// Nobody could do it. An open website with a newer database is better than a closed one.
					rename( self::file( 'back' ), self::file( 'undone' ) );
				} elseif ( self::hold( 'data' ) ) {
					// Read again: another request can have done it a moment ago.
					self::$data = self::read( 'back' );
					if ( self::$data ) {
						// A saved page of a cache would end this request before WordPress can put the database back. // lane 157
						add_filter(
							'enable_loading_advanced_cache_dropin',
							static function () {
								return false;
							}
						);
					}
				} elseif ( 'cli' !== PHP_SAPI ) {
					self::close_door();
				}
				return null;
			}
			$undone = self::read( 'undone' );
			if ( $undone && 'cli' !== PHP_SAPI && ! is_file( self::folder() . '/fresh' ) ) {
				self::forget( $undone );
			}
			$done = self::read( 'done' );
			if ( $done && is_file( ABSPATH . '.maintenance' ) && self::hold( 'lock' ) ) {
				self::open_page( $done ); // The new version stays, and PHP was killed before WordPress took its page away.
			}
			if ( ! $undone && ! $done && ! self::read( 'open' ) ) {
				$note = self::folder() . '/note';
				if ( is_file( $note ) ) {
					if ( ! self::hold( 'lock' ) ) {
						return null; // The request is alive, and opens the update in this moment.
					}
					// It was killed before that. Only the page that it has seen goes away.
					self::open_page( array( 'time' => PHP_INT_MAX, 'page' => (int) file_get_contents( $note ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				}
				self::leave();
			}
			return null;
		}

		/**
		 * An update runs. Only its own test requests pass, and the command line.
		 *
		 * @param array $open Update.
		 * @return GuardNgin_Guard|null
		 */
		private static function pass( $open ) {
			$token = isset( $_SERVER['HTTP_X_GUARDNGIN_TOKEN'] ) && is_string( $_SERVER['HTTP_X_GUARDNGIN_TOKEN'] ) ? $_SERVER['HTTP_X_GUARDNGIN_TOKEN'] : ''; // phpcs:ignore WordPress.Security -- only compared.
			$step  = isset( $_SERVER['HTTP_X_GUARDNGIN_STEP'] ) ? $_SERVER['HTTP_X_GUARDNGIN_STEP'] : ''; // phpcs:ignore WordPress.Security -- only compared.
			if ( ! hash_equals( $open['token'], hash( 'sha256', $token ) ) ) {
				if ( 'cli' !== PHP_SAPI ) {
					self::close_door();
				}
				return null;
			}
			if ( 'prove' === $step ) {
				self::head( 200 );
				header( 'Content-Type: application/json' );
				echo json_encode( array( 'guardngin' => $open['id'], 'held' => true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- WordPress is not loaded.
				exit;
			}
			if ( 'fresh' === $step ) {
				self::forget( $open );
			}
			add_filter(
				'enable_maintenance_mode',
				static function () {
					return false;
				}
			);
			add_filter(
				'wp_loaded',
				static function ( $x = null ) use ( $open ) {
					if ( ! headers_sent() ) {
						header( 'X-GuardNgin-Loaded: ' . ( in_array( realpath( $open['main'] ), get_included_files(), true ) ? 'yes' : 'no' ) );
					}
					return $x;
				},
				0
			);
			return new self( $open );
		}

		/** End of a test request: say when it ended with an error. No email of WordPress for it. */
		public function handle() {
			if ( isset( $this->state['things'] ) ) {
				$this->deleted();
				return;
			}
			$e = error_get_last();
			if ( ! $e || ! in_array( $e['type'], self::FATAL, true ) ) {
				return;
			}
			$file = str_replace( '\\', '/', $e['file'] );
			$base = str_replace( '\\', '/', WP_CONTENT_DIR ) . '/';
			$say  = array(
				'id'   => $this->state['id'],
				'text' => substr( preg_replace( '~\s+~', ' ', str_replace( array( $base, str_replace( '\\', '/', ABSPATH ) ), '', strtok( $e['message'], "\n" ) ) ), 0, 200 ),
				'file' => 0 === strpos( $file, $base ) ? substr( $file, strlen( $base ) ) : basename( $file ),
				'line' => (int) $e['line'],
				'own'  => 0 === strpos( $file, str_replace( '\\', '/', $this->state['path'] ) . '/' ),
			);
			$list = self::folder() . '/errors.php'; // Nobody can read it from outside, also where the server does not know .htaccess.
			@file_put_contents( $list, ( is_file( $list ) ? '' : self::HEAD ) . json_encode( $say, JSON_PARTIAL_OUTPUT_ON_ERROR ) . "\n", FILE_APPEND ); // phpcs:ignore WordPress -- WordPress may not be loaded.
			if ( ! headers_sent() ) {
				header( 'X-GuardNgin-Fatal: yes' );
				self::code( 500 );
			}
			echo "\n<!-- guardngin-fatal -->";
		}

		/** Everybody else waits. */
		private static function close_door() {
			self::head( 503 );
			if ( ! headers_sent() ) {
				header( 'Retry-After: 30' );
				header( 'Content-Type: text/html; charset=utf-8' );
			}
			// Somebody has sent a form: a page that opens again by itself would look as if it had arrived.
			$sent = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
			$text = $sent ? 'This website gets an update. What you sent did not arrive. Please go back and send it again in a minute.' : 'This website gets an update. The page opens by itself when it is ready.';
			$sent || self::own_page();
			echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">' . ( $sent ? '' : '<meta http-equiv="refresh" content="15">' ) . '<title>Back in a minute</title></head><body style="font:18px/1.5 sans-serif;margin:15vh auto;max-width:32em;padding:0 1em;text-align:center"><h1>Back in a minute</h1><p>' . $text . '</p></body></html>';
			exit;
		}

		/**
		 * join 1.7.0: the page with the logo that GuardNgin has written for WordPress, and that WordPress itself reads as early as this.
		 * It needs nothing of WordPress. Somebody else's page can need more, so then the simple page comes, also when this one is broken.
		 */
		private static function own_page() {
			$file = WP_CONTENT_DIR . '/maintenance.php';
			$text = is_file( $file ) ? (string) @file_get_contents( $file, false, null, 0, 200 ) : ''; // phpcs:ignore WordPress -- WordPress is not loaded.
			if ( 0 !== strpos( $text, '<?php' ) || ! strpos( $text, 'GuardNgin writes this file' ) ) {
				return;
			}
			$level = ob_get_level();
			ob_start();
			try {
				include $file;
				$html = (string) ob_get_clean();
			} catch ( Throwable $e ) {
				$html = '';
			}
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			if ( strpos( $html, '</html>' ) ) {
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- GuardNgin has written it.
				exit;
			}
		}

		/**
		 * The code of the answer. Not with http_response_code(): after a code of WordPress, such as for a page that is not there, it does
		 * nothing and gives a warning.
		 *
		 * @param int $code Code.
		 */
		private static function code( $code ) {
			$with = isset( $_SERVER['SERVER_PROTOCOL'] ) && in_array( $_SERVER['SERVER_PROTOCOL'], array( 'HTTP/1.0', 'HTTP/2', 'HTTP/2.0', 'HTTP/3' ), true ) ? $_SERVER['SERVER_PROTOCOL'] : 'HTTP/1.1'; // phpcs:ignore WordPress.Security -- one of this list.
			$say  = array( 200 => 'OK', 500 => 'Internal Server Error', 503 => 'Service Unavailable' );
			header( $with . ' ' . $code . ' ' . $say[ $code ], true, $code );
		}

		/**
		 * Start of an answer that nobody may keep.
		 *
		 * @param int $code Code.
		 */
		private static function head( $code ) {
			if ( headers_sent() ) {
				return; // wp-cron.php says goodbye before it loads WordPress.
			}
			self::code( $code );
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
			header( 'X-Robots-Tag: noindex' );
		}

		/**
		 * Name of a file of the update.
		 *
		 * @param string $name open, back, undone or done.
		 * @return string
		 */
		public static function file( $name ) {
			return self::folder() . '/' . $name . '.php';
		}

		/**
		 * Read one of them.
		 *
		 * @param string $name See file().
		 * @return array|null
		 */
		public static function read( $name ) {
			clearstatcache();
			$file = self::file( $name );
			$text = is_file( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
			$all  = 0 === strpos( $text, self::HEAD ) ? json_decode( substr( $text, strlen( self::HEAD ) ), true ) : null;
			foreach ( array( 'id', 'token', 'path', 'old', 'bad', 'main', 'until', 'time' ) as $key ) {
				if ( ! isset( $all[ $key ] ) ) {
					return null;
				}
			}
			$in = self::folder() . '/' . $all['id'] . '/';
			return preg_match( '~^\w{12,}$~D', $all['id'] ) && false === strpos( $all['path'] . $all['old'] . $all['bad'], '..' ) && 0 === strpos( $all['old'], $in ) && 0 === strpos( $all['bad'], $in ) ? $all : null;
		}

		/**
		 * Take a lock, without waiting. It stays until this request ends, however it ends.
		 *
		 * @param string $name lock, door or data. Or clean: the door of a deletion.
		 * @param bool   $wait Wait for it?
		 * @return bool
		 */
		public static function hold( $name, $wait = false ) {
			if ( isset( self::$held[ $name ] ) ) {
				return true;
			}
			$h = @fopen( 'clean' === $name ? WP_CONTENT_DIR . self::CLEAN . '/door' : self::folder() . '/' . $name, 'c' ); // phpcs:ignore WordPress
			if ( ! $h || ! flock( $h, $wait ? LOCK_EX : LOCK_EX | LOCK_NB ) ) {
				return false;
			}
			self::$held[ $name ] = $h;
			return true;
		}

		/**
		 * Give a lock back.
		 *
		 * @param string $name Lock.
		 */
		public static function release( $name ) {
			if ( isset( self::$held[ $name ] ) ) {
				flock( self::$held[ $name ], LOCK_UN );
				fclose( self::$held[ $name ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				unset( self::$held[ $name ] );
			}
		}

		/**
		 * The new version stays.
		 *
		 * @param string $id Update.
		 * @return bool False = it is not open any more: the old one is back.
		 */
		public static function keep( $id ) {
			if ( ! self::hold( 'door', true ) ) {
				return false;
			}
			self::room();
			$open = self::read( 'open' );
			$ok   = $open && $id === $open['id'] && rename( self::file( 'open' ), self::file( 'done' ) );
			self::release( 'door' );
			return $ok;
		}

		/**
		 * The old version comes back. Can be done again when it was killed in the middle.
		 *
		 * @param string $id Update.
		 * @return bool Is the old folder at its place, and nothing open?
		 */
		public static function undo( $id ) {
			if ( ! self::hold( 'door', true ) ) {
				return false;
			}
			self::room();
			$open = self::read( 'open' );
			$ok   = true;
			if ( $open && $id === $open['id'] ) {
				$ok = self::swap( $open );
				if ( $ok ) {
					self::forget( $open );
					$name = empty( $open['data'] ) ? 'undone' : 'back';
					$ok   = rename( self::file( 'open' ), self::file( $name ) );
					$ok && touch( self::file( $name ) );
				}
			}
			self::release( 'door' );
			return $ok;
		}

		/**
		 * join 1.7.0: the old folder comes back for a test, and the website stays closed. The update is still open, so a kill at any place
		 * ends in undo(), which finds the old folder in its place or in the folder of the update.
		 *
		 * @param string $id Update.
		 * @return bool Is the old folder at its place, and the update still open?
		 */
		public static function before( $id ) {
			if ( ! self::hold( 'door', true ) ) {
				return false;
			}
			$open = self::read( 'open' );
			$ok   = $open && $id === $open['id'] && self::swap( $open );
			$ok && self::forget( $open );
			self::release( 'door' );
			return $ok;
		}

		/** On a full disk even a new name can need some room. This file has kept it since the start of the update. */
		private static function room() {
			$file = self::folder() . '/room';
			is_file( $file ) && @unlink( $file ); // phpcs:ignore WordPress
		}

		/**
		 * Put the old folder at its place. The other one is not deleted here.
		 *
		 * @param array $open Update.
		 * @return bool
		 */
		private static function swap( $open ) {
			if ( is_dir( $open['old'] ) ) {
				if ( file_exists( $open['path'] ) ) {
					for ( $n = 1; file_exists( $open['bad'] . $n ); $n++ ) {
						continue;
					}
					if ( ! rename( $open['path'], $open['bad'] . $n ) ) {
						return false;
					}
				}
				if ( ! rename( $open['old'], $open['path'] ) ) {
					return false;
				}
			}
			self::open_page( $open );
			clearstatcache();
			return true;
		}

		/**
		 * Take the maintenance page of an update away that was killed. Not the one of somebody else.
		 *
		 * @param array $x time: ours is not older than that. page: or it is exactly from this time.
		 */
		private static function open_page( $x ) {
			$page = ABSPATH . '.maintenance';
			if ( is_file( $page ) && preg_match( '~upgrading\s*=\s*(\d+)~', (string) file_get_contents( $page ), $m ) && ( (int) $m[1] >= $x['time'] || ! empty( $x['page'] ) && (int) $m[1] === $x['page'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				unlink( $page ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}

		/**
		 * PHP keeps files in its memory: it must read the ones of this folder again. The command line cannot do that for the website, so
		 * then the next request of a visitor does it.
		 *
		 * @param array $state Update.
		 */
		private static function forget( $state ) {
			$done = self::folder() . '/fresh';
			if ( 'cli' === PHP_SAPI ) {
				is_file( $done ) && unlink( $done ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				return;
			}
			if ( function_exists( 'opcache_invalidate' ) && is_dir( $state['path'] ) ) {
				foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $state['path'], FilesystemIterator::SKIP_DOTS ) ) as $file ) {
					if ( 'php' === strtolower( $file->getExtension() ) ) {
						@opcache_invalidate( $file->getPathname(), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a hosting company can forbid it.
					}
				}
			}
			touch( $done );
		}

		/** Nothing is open: this file goes. Only the copy in wp-content, never the one in the plugin. */
		private static function leave() {
			if ( self::away() ) {
				return; // lane deletions-safe
			}
			if ( WP_CONTENT_DIR . '/fatal-error-handler.php' === __FILE__ || realpath( WP_CONTENT_DIR . '/fatal-error-handler.php' ) === __FILE__ ) {
				@unlink( __FILE__ ); // phpcs:ignore WordPress
			}
		}
	}
}

// Only as the copy in wp-content. GuardNgin itself reads this file for the functions.
return 'fatal-error-handler.php' === basename( __FILE__ ) ? GuardNgin_Guard::start() : null;
