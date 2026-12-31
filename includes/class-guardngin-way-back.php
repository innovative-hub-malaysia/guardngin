<?php
/**
 * The way back when a new version of GuardNgin does not work on this website.
 *
 * The request that installs the new version still has the old code in memory. So the old code looks at the website
 * afterwards, and it can do that also when the new version cannot load at all.
 *
 * Before the files change it keeps a copy of the folder. When the website does not answer afterwards, the two versions
 * change places and it asks again. Only when the website answers then, the new version is to blame and the old one stays.
 * Otherwise something else is wrong, or the server cannot reach itself, and the new version comes back.
 *
 * Not covered: the process is killed in these seconds and the new version cannot load either.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Way_Back
 */
class GuardNgin_Way_Back {

	/** Option while an update is not judged yet: from, to, time. Also the timed job for when the process was killed. */
	const OPEN = 'guardngin_open_update';

	/** Folders in wp-content, only there during an update. */
	const COPY  = 'guardngin-before';
	const OTHER = 'guardngin-swap';

	/** After this time the process that updated is gone. */
	const LATE = 10 * MINUTE_IN_SECONDS;

	/**
	 * Seconds before a question, so the server sees the new files.
	 *
	 * @var int
	 */
	public static $pause = 3;

	/**
	 * Are the files of the new version there? Only known in the request that updates.
	 *
	 * @var bool
	 */
	private static $installed = false;

	/**
	 * Keep a copy of the present version, before WordPress changes a file.
	 *
	 * @param string $to New version.
	 * @return string Why there is no copy. Empty = it is there.
	 */
	public static function begin( $to ) {
		// Everything that is needed afterwards. Later the files are those of another version.
		guardngin_load_checks();
		self::$installed = false;
		$fs              = self::files();
		if ( ! $fs ) {
			return 'WordPress has no access to the files';
		}
		self::clean( $fs );
		$copied = copy_dir( self::live( $fs ), $fs->wp_content_dir() . self::COPY );
		if ( is_wp_error( $copied ) || ! self::same() ) {
			self::clean( $fs );
			return is_wp_error( $copied ) ? rtrim( $copied->get_error_message(), '.' ) : 'the copy is not complete';
		}
		update_option( self::OPEN, array( 'from' => GUARDNGIN_VERSION, 'to' => $to, 'time' => time() ), false );
		wp_clear_scheduled_hook( self::OPEN );
		wp_schedule_single_event( time() + self::LATE, self::OPEN );
		add_filter( 'upgrader_install_package_result', array( __CLASS__, 'installed' ), PHP_INT_MAX, 2 );
		// Before all others: they see the version that stays.
		add_action( 'upgrader_process_complete', array( __CLASS__, 'judge' ), 1, 2 );
		// After WordPress has put its own copy back, when the update stopped half way.
		add_action( 'shutdown', array( __CLASS__, 'finish' ), 200 );
		return '';
	}

	/**
	 * Did WordPress put the new files in place?
	 *
	 * @param array|WP_Error $result Result.
	 * @param array          $extra  What was updated.
	 * @return array|WP_Error Not changed.
	 */
	public static function installed( $result, $extra = array() ) {
		if ( isset( $extra['plugin'] ) && GUARDNGIN_BASENAME === $extra['plugin'] ) {
			self::$installed = $result && ! is_wp_error( $result );
		}
		return $result;
	}

	/**
	 * The update is done and visitors can see the website again.
	 *
	 * @param object $upgrader Upgrader of WordPress.
	 * @param array  $extra    What was updated: "plugin" for one, "plugins" after a click.
	 */
	public static function judge( $upgrader, $extra = array() ) {
		$ours = isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : ( isset( $extra['plugins'] ) ? (array) $extra['plugins'] : array() );
		if ( ! self::$installed || ! in_array( GUARDNGIN_BASENAME, $ours, true ) ) {
			return;
		}
		$error = self::decide();
		if ( $error && is_object( $upgrader ) ) {
			// The first is the answer of an automatic update, the second one is shown after a click.
			$upgrader->result = $error;
			if ( isset( $upgrader->skin ) && is_object( $upgrader->skin ) ) {
				$upgrader->skin->error( $error );
			}
		}
	}

	/**
	 * The end of the request that updated. Is there still something to do?
	 */
	public static function finish() {
		if ( ! get_option( self::OPEN ) ) {
			return;
		}
		if ( self::$installed ) {
			self::decide();
			return;
		}
		// The update stopped. Nothing may be missing then.
		$fs = self::files();
		if ( ! $fs || ( ! self::same() && is_wp_error( move_dir( $fs->wp_content_dir() . self::COPY, self::live( $fs ), true ) ) ) ) {
			return;
		}
		self::close( $fs );
	}

	/**
	 * The process that updated was killed before it could look. The version that is here now does it.
	 */
	public static function resume() {
		guardngin_load_checks();
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::OPEN );
			return;
		}
		$open = GuardNgin_Lock::fresh( self::OPEN );
		$mine = is_array( $open ) && $open['time'] <= time() - self::LATE + 5;
		if ( $mine ) {
			update_option( self::OPEN, array( 'time' => time() ) + $open, false );
		}
		GuardNgin_Lock::give( $lock );
		if ( ! $mine ) {
			return;
		}
		if ( GUARDNGIN_VERSION === $open['to'] && self::list_of( WP_CONTENT_DIR . '/' . self::COPY ) ) {
			self::decide();
			return;
		}
		$fs = self::files();
		if ( $fs ) {
			self::close( $fs );
		}
	}

	/**
	 * Does the website work with the new version? When not, and it does with the old one, the old one stays.
	 *
	 * @return WP_Error|null Error = the version before is back.
	 */
	private static function decide() {
		$open = get_option( self::OPEN );
		$fs   = self::files();
		// While WordPress says "under maintenance" there is nothing to see. The end of the request or the timer looks again.
		if ( ! is_array( $open ) || ! $fs || file_exists( ABSPATH . '.maintenance' ) ) {
			return null;
		}
		$why = self::trouble();
		if ( ! $why ) {
			self::close( $fs );
			return null;
		}
		return GuardNgin_Events::own(
			static function () use ( $open, $fs, $why ) {
				if ( ! self::swap( $fs ) ) {
					self::close( $fs, false );
					GuardNgin_Events::add( 'update', 'updates-itself', 'todo', 'GuardNgin ' . $open['to'] . ': the website does not answer, and the version before could not be put back', array( 'why' => $why ) );
					return null;
				}
				if ( self::trouble() && self::swap( $fs ) ) {
					self::close( $fs );
					GuardNgin_Events::add( 'update', 'updates-itself', 'info', 'GuardNgin ' . $open['to'] . ' is installed, but could not be checked: the website does not answer, also not with the version before', array( 'why' => $why ) );
					return null;
				}
				update_option( GuardNgin_Updates::BAD, array( 'version' => $open['to'], 'time' => time(), 'why' => $why ), false );
				// GuardNgin_Record keeps the versions of its last look. This one is our own work, not an old version from outside.
				$seen = get_option( 'guardngin_versions' );
				if ( isset( $seen[ 'plugin:' . GUARDNGIN_BASENAME ] ) ) {
					$seen[ 'plugin:' . GUARDNGIN_BASENAME ] = $open['from'];
					update_option( 'guardngin_versions', $seen, false );
				}
				self::close( $fs );
				GuardNgin_Updates::soon();
				GuardNgin_Events::add( 'update', 'updates-itself', 'info', 'GuardNgin ' . $open['to'] . ' did not work here, version ' . $open['from'] . ' is back', array( 'why' => $why ) );
				return new WP_Error( 'guardngin_put_back', 'GuardNgin ' . $open['to'] . ' did not work on this website: ' . $why . '. Version ' . $open['from'] . ' is back.' );
			},
			'update'
		);
	}

	/**
	 * What is wrong with the website? Asked twice, so one slow answer is no reason. "Forbidden" or "not found" is an
	 * answer: the login can be hidden.
	 *
	 * @return string Empty = it works.
	 */
	private static function trouble() {
		$why = '';
		for ( $i = 0; $i < 2; $i++ ) {
			sleep( self::$pause );
			$why = '';
			// The login only when the home page works: WordPress emails the administrator about an error there.
			foreach ( array( 'the home page' => home_url( '/' ), 'the login page' => wp_login_url() ) as $name => $url ) {
				$r = GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_generate_password( 8, false ), $url ), array( 'timeout' => 10 ) );
				if ( ! $r['code'] || $r['code'] >= 500 ) {
					$why = $name . ' ' . GuardNgin_Tools::answer( $r );
				} elseif ( 200 === $r['code'] && '' === trim( $r['body'] ) ) {
					$why = $name . ' is empty';
				}
				if ( $why ) {
					break;
				}
			}
			if ( ! $why ) {
				break;
			}
		}
		return $why;
	}

	/**
	 * The version that is live and the one in the copy change places.
	 *
	 * @param object $fs Files.
	 * @return bool False = nothing changed.
	 */
	private static function swap( $fs ) {
		$live  = self::live( $fs );
		$copy  = $fs->wp_content_dir() . self::COPY;
		$other = $fs->wp_content_dir() . self::OTHER;
		if ( is_wp_error( move_dir( $live, $other, true ) ) ) {
			return false;
		}
		if ( is_wp_error( move_dir( $copy, $live ) ) ) {
			move_dir( $other, $live, true );
			return false;
		}
		move_dir( $other, $copy, true );
		return true;
	}

	/**
	 * All is decided.
	 *
	 * @param object $fs    Files.
	 * @param bool   $clean Delete our copy too.
	 */
	private static function close( $fs, $clean = true ) {
		delete_option( self::OPEN );
		wp_clear_scheduled_hook( self::OPEN );
		if ( $clean ) {
			self::clean( $fs );
		}
	}

	/**
	 * Delete our own copies.
	 *
	 * @param object $fs Files.
	 */
	private static function clean( $fs ) {
		foreach ( array( self::COPY, self::OTHER ) as $name ) {
			if ( $fs->exists( $fs->wp_content_dir() . $name ) ) {
				$fs->delete( $fs->wp_content_dir() . $name, true );
			}
		}
	}

	/**
	 * Folder of this plugin, as the file access of WordPress sees it.
	 *
	 * @param object $fs Files.
	 * @return string
	 */
	private static function live( $fs ) {
		return $fs->wp_plugins_dir() . dirname( GUARDNGIN_BASENAME );
	}

	/**
	 * Is the copy complete, and the same as what is live?
	 *
	 * @return bool
	 */
	private static function same() {
		$copy = self::list_of( WP_CONTENT_DIR . '/' . self::COPY );
		return $copy && self::list_of( WP_PLUGIN_DIR . '/' . dirname( GUARDNGIN_BASENAME ) ) === $copy;
	}

	/**
	 * Files of a folder with their fingerprint.
	 *
	 * @param string $dir Folder.
	 * @return array
	 */
	private static function list_of( $dir ) {
		$all = array();
		if ( is_dir( $dir ) ) {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
				$all[ substr( $file->getPathname(), strlen( $dir ) ) ] = md5_file( $file->getPathname() );
			}
			ksort( $all );
		}
		return $all;
	}

	/**
	 * The file access of WordPress.
	 *
	 * @return object|null
	 */
	private static function files() {
		global $wp_filesystem;
		if ( ! is_object( $wp_filesystem ) ) {
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			if ( ! WP_Filesystem() ) {
				return null;
			}
		}
		return $wp_filesystem;
	}
}
