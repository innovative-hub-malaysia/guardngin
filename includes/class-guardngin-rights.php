<?php
/**
 * Rights of files: who on the server may read and change them.
 *
 * On a shared server other accounts are on the same disk. What "everybody" may change, they may change. Where PHP runs
 * as the owner of the files, nobody else needs that right, and wp-config.php needs no reader besides its owner and group.
 * Where PHP runs as another user (www-data), the website writes and reads only because others may: then nothing is
 * changed here, and a person is asked.
 *
 * So the first question is always who PHP is, and the website itself answers it in a request of its own: the command line
 * and a timer of the server can run as somebody else.
 *
 * Rights are only ever taken away. Before the first change the old rights of every file are written down, for Undo, and
 * for a later request when PHP is killed in the middle.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Rights
 */
class GuardNgin_Rights {

	/** Option: what the last check found (all, group = packed lists, many), and when the group lost its right (taken). */
	const STATE = 'guardngin_rights';

	/** So many files are changed at once and written down for Undo. For more a person is asked. */
	const MAX = 500;

	/** Did the group get its right back within so many days, the server does it: not again and again. */
	const DAYS = 60;

	/** Folders of backup plugins. They are left alone. */
	const BACKUPS = '~backup|updraft|wpvivid|backwpup|duplicator|snapshot|ai1wm~i';

	/** Groups that this PHP is in. Null = ask the server. Only the tests change it. @var array|null */
	public static $groups = null;

	/** Old rights of the change that is not tested yet. @var array */
	private static $open = array();

	/**
	 * Go through the files of WordPress, in as many requests as it needs. Folders at the top that are not of WordPress can
	 * be other websites: only the files beside them are looked at.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null What was found, see known(). Null = go on in the next request.
	 */
	public static function look( $job ) {
		$d = &$job->data;
		if ( ! $d ) {
			$d = array( 'root' => 0, 'at' => '', 'skip' => '', 'n' => 0, 'all' => array(), 'group' => array(), 'many' => array( 'all' => 0, 'group' => 0 ), 'left' => 0, 'open' => 0, 'names' => array(), 'wanted' => self::is_group_wanted(), 'owner' => self::owner() );
			self::see( '.', $d );
			foreach ( GuardNgin_Sight::names( ABSPATH ) as $name ) {
				is_dir( ABSPATH . $name ) || self::see( $name, $d );
			}
		}
		foreach ( array_slice( self::roots(), $d['root'] ) as $root ) {
			'' === $d['at'] && self::see( $root, $d );
			$each = static function ( $file, $s ) use ( &$d ) {
				self::see( substr( $file->getPathname(), strlen( ABSPATH ) ), $d, $s );
			};
			if ( ! GuardNgin_Tools::walk( ABSPATH . $root, $each, $d['at'] ) ) {
				return null;
			}
			++$d['root'];
			$d['at'] = '';
		}
		return self::known( $d );
	}

	/**
	 * Look at one file or folder.
	 *
	 * @param string $path Path from the folder of WordPress, "." = this folder.
	 * @param array  $d    Findings so far.
	 * @param array  $s    As lstat(), when somebody asked already.
	 */
	private static function see( $path, &$d, $s = null ) {
		if ( '' !== $d['skip'] && 0 === strpos( $path, $d['skip'] . '/' ) ) {
			return;
		}
		$s = $s ? self::short( $s ) : self::stat( $path );
		if ( ! $s ) {
			return;
		}
		++$d['n'];
		$other = $s['dir'] && self::is_other( $path );
		if ( $other ) {
			$d['skip'] = $path;
		}
		// The database keeps no text with broken letters, so such a name cannot be written down for Undo.
		$clean = 1 === preg_match( '//u', $path );
		$all   = (bool) ( $s['mode'] & 02 );
		if ( $all ) {
			++$d['open'];
			if ( $clean && count( $d['names'] ) < 3 ) {
				$d['names'][] = $path;
			}
		}
		if ( self::is_config( $path ) || self::less( $path, $s['mode'], $d['wanted'] ) === $s['mode'] ) {
			// wp-config.php has a point of its own.
			return;
		}
		if ( $other || ! $clean || $s['uid'] !== $d['owner'] || self::hands_on( $s ) ) {
			$d['left'] += $all ? 1 : 0;
			return;
		}
		$kind = $all ? 'all' : 'group';
		if ( ++$d['many'][ $kind ] <= self::MAX ) {
			$d[ $kind ][ $path ] = $s['mode'];
		}
	}

	/**
	 * Keep the findings for the fix, and say them.
	 *
	 * @param array $d Findings of look().
	 * @return array n = files looked at, many = all (everybody may change them) and group (only the group), left = everybody
	 *               may change them, but GuardNgin leaves them alone, names = at most three, by = own, other or empty, back
	 *               = day on which the group lost its right that it has again.
	 */
	private static function known( $d ) {
		$was   = self::state();
		$taken = isset( $was['taken'] ) ? (int) $was['taken'] : 0;
		if ( ! GuardNgin_Site::readonly() ) {
			$sum = $d['open'] ? md5( $d['open'] . implode( '|', $d['names'] ) ) : '';
			if ( $sum && ( ! isset( $was['seen'] ) || $was['seen'] !== $sum ) ) {
				GuardNgin_Events::add( 'file', 'rights-open', 'info', 'Files and folders that everybody on the server could change: ' . $d['open'], array( 'what' => self::names( $d['names'] ), 'found' => 'check' ) );
			}
			update_option( self::STATE, array( 'time' => time(), 'all' => self::pack( $d['all'] ), 'group' => self::pack( $d['group'] ), 'many' => $d['many'], 'taken' => $taken, 'seen' => $sum ), false );
		}
		$names = array_keys( $d['all'] + $d['group'] );
		return array(
			'n'     => $d['n'],
			'many'  => $d['many'],
			'left'  => $d['left'],
			'names' => self::names( $names ? $names : $d['names'] ),
			'by'    => array_sum( $d['many'] ) || $d['left'] ? self::by( self::who() ) : 'own',
			'back'  => self::is_back( $taken ) ? $taken : 0,
		);
	}

	/**
	 * Take the right to change files away from others: the files that the last check found. When there was no check, or
	 * all of these are done, all files are looked at now: an empty list alone does not say that everything is in order.
	 *
	 * @param bool $auto No person has clicked: too many files, or a right that comes back, are left alone.
	 * @return array ok, message, old, new, later.
	 */
	public static function tighten( $auto ) {
		$no = is_main_site() ? self::refused() : array( 'ok' => false, 'message' => 'The main site of this network takes care of the files. Nothing was changed.' );
		if ( $no ) {
			return $no;
		}
		$list = self::found( $auto );
		$plan = self::plan( $list );
		$k    = self::state();
		$left = 0;
		if ( ! $plan ) {
			$job = new GuardNgin_Job();
			GuardNgin_Job::watch( false ); // Nobody keeps this place, so only the time ends it.
			do {
				$now = self::look( $job );
				if ( ! $now && ! GuardNgin_Job::more() ) {
					return array( 'ok' => false, 'message' => 'GuardNgin must look at all files first, and that takes longer than one click. Nothing was changed. Press "Check again" in the part Files, and then the button there.', 'later' => true );
				}
			} while ( ! $now );
			GuardNgin_Job::watch( true );
			$list = self::found( $auto );
			$plan = self::plan( $list );
			$k    = self::state();
			$left = $now['left'];
		}
		$more = array_sum( $k['many'] ) - count( $list );
		if ( ! $plan && $more > 0 ) {
			return array( 'ok' => false, 'message' => 'A person must decide about these files. Nothing was changed.', 'later' => true );
		}
		if ( ! $plan && $left ) {
			return array( 'ok' => false, 'message' => 'Everybody on the server may change some files and folders that belong to another user, to a backup or to another website, or that hand on their group to new files: ' . $left . '. GuardNgin leaves them alone, so nothing was changed.', 'later' => true );
		}
		$r = self::start( $plan );
		if ( $r['ok'] && $more > 0 ) {
			$r['message'] .= ' Files and folders for the next time: ' . $more . '.';
		}
		return $r;
	}

	/**
	 * The files that the last look has found, at most as many as are changed at once.
	 *
	 * @param bool $auto See tighten().
	 * @return array Paths.
	 */
	private static function found( $auto ) {
		$k    = self::state();
		$list = array();
		foreach ( array( 'all', 'group' ) as $kind ) {
			if ( empty( $k[ $kind ] ) || ( $auto && ( $k['many'][ $kind ] > self::MAX || ( 'group' === $kind && self::is_back( $k['taken'] ) ) ) ) ) {
				continue;
			}
			$list += self::unpack( $k[ $kind ] );
		}
		return array_keys( array_slice( $list, 0, self::MAX, true ) );
	}

	/**
	 * Stricter rights for wp-config.php, and for the copies that All-In-One Security makes of it.
	 *
	 * @return array ok, message, old, new, later.
	 */
	public static function close_config() {
		$no = self::refused();
		return $no ? $no : self::start( self::plan( array_filter( array_merge( array( self::config() ), self::copies() ) ) ) );
	}

	/**
	 * Why may nothing be changed here? The website is asked now.
	 *
	 * @return array|null ok, message, later. Null = it may.
	 */
	private static function refused() {
		if ( null === self::owner() ) {
			return array( 'ok' => false, 'message' => self::no_owner() . ' Nothing was changed.' );
		}
		// lane slow: when this answer took so long that none is left for the test, the next request begins with it.
		$known = GuardNgin_Pace::known( 'rights' );
		$by    = $known ? 'own' : self::by( self::who() );
		if ( 'own' === $by ) {
			return $known || GuardNgin_Job::left() >= GuardNgin_Pace::need() || ! GuardNgin_Pace::know( 'rights' ) ? null : GuardNgin_Pace::once_more();
		}
		return 'other' === $by
			? array( 'ok' => false, 'message' => 'PHP runs here as another user than the owner of the files. Nothing was changed.' )
			: array( 'ok' => false, 'message' => 'The website gave no clear answer as which user PHP runs. Nothing was changed.', 'later' => true, 'unsure' => true );
	}

	/**
	 * The owner of wp-config.php is the owner of the website. Why is that not known here?
	 *
	 * @return string Empty = it is known.
	 */
	public static function no_owner() {
		if ( null !== self::owner() ) {
			return '';
		}
		return self::config() ? 'wp-config.php is only a link to another file here, so GuardNgin leaves the rights of the files alone.' : 'GuardNgin did not find wp-config.php, so it leaves the rights of the files alone.';
	}

	/**
	 * What would change? Only files of the owner of the website.
	 *
	 * @param array $paths Paths.
	 * @return array Path => old and new rights.
	 */
	private static function plan( $paths ) {
		$wanted = self::is_group_wanted();
		$owner  = self::owner();
		$plan   = array();
		foreach ( $paths as $path ) {
			$s   = self::stat( $path );
			$new = $s && $s['uid'] === $owner && ! self::hands_on( $s ) ? self::less( $path, $s['mode'], $wanted ) : null;
			if ( null !== $new && $new !== $s['mode'] ) {
				$plan[ $path ] = array( $s['mode'], $new );
			}
		}
		return $plan;
	}

	/**
	 * Take rights away, and test the website.
	 *
	 * @param array $plan Path => old and new rights. The caller has looked at the files just now.
	 * @return array ok, message, old, new, later.
	 */
	private static function start( $plan ) {
		if ( ! $plan ) {
			return array( 'ok' => true, 'message' => 'These files have the right rights already.' );
		}
		if ( ! GuardNgin_Fixes::note( self::pack( $plan ), array( 'files' => count( $plan ) ) ) ) {
			return array( 'ok' => false, 'message' => 'The old rights could not be written down, so nothing was changed.' );
		}
		return self::run( $plan );
	}

	/**
	 * Change them, and test it. With "exit" or a fatal error in the middle the old rights come back.
	 *
	 * @param array $plan Path => old and new rights.
	 * @return array ok, message, old, new, later.
	 */
	private static function run( $plan ) {
		self::$open = $plan;
		register_shutdown_function( array( __CLASS__, 'stopped' ) );
		foreach ( $plan as $path => $two ) {
			self::set( $path, $two[0], $two[1] );
		}
		$r          = self::test( $plan );
		self::$open = array();
		return $r;
	}

	/**
	 * PHP was killed after the first change: go on with it now.
	 *
	 * @param array $old  Packed list with old and new rights.
	 * @param array $new  Not used.
	 * @param bool  $back The test breaks off every time: only put the old rights back.
	 * @return array ok, message, old, new, later.
	 */
	public static function finish( $old, $new, $back ) {
		$plan = self::unpack( $old );
		if ( $back ) {
			return array( 'ok' => false, 'message' => 'The test broke off every time.' . self::say_back( self::back( $plan ) ), 'later' => true );
		}
		return self::run( $plan );
	}

	/** The request ends before the test did. */
	public static function stopped() {
		self::back( self::$open );
		self::$open = array();
	}

	/**
	 * The rights are changed. Does the website go on with them?
	 *
	 * @param array $plan Path => old and new rights.
	 * @return array ok, message, old, new, later.
	 */
	private static function test( $plan ) {
		$done = array();
		foreach ( $plan as $path => $two ) {
			$s = self::stat( $path );
			if ( $s && self::is( $s, $two[1] ) ) {
				$done[ $path ] = $two;
			}
		}
		if ( ! $done ) {
			return array( 'ok' => false, 'message' => 'The server did not let GuardNgin change the rights. Everything is as before.', 'later' => true );
		}
		// A second time: one answer can get lost.
		if ( 'own' !== self::by( self::who() ) && 'own' !== self::by( self::who() ) ) {
			// lane slow: an error is an answer, too. Without one nobody knows if it was the change.
			return array( 'ok' => false, 'message' => 'The website did not answer after the change.' . self::say_back( self::back( $done ) ), 'later' => true ) + ( GuardNgin_Check_Php::$code ? array() : array( 'unsure' => true ) );
		}
		$say  = array();
		$many = array();
		foreach ( $done as $path => $two ) {
			if ( self::config() === $path ) {
				$say[] = 'wp-config.php had the rights ' . decoct( $two[0] ) . ' and has ' . decoct( $two[1] ) . ' now.';
			} elseif ( self::is_copy( $path ) ) {
				$say['copy'] = 'The copies of wp-config.php in wp-content/aiowps_backups can only be read by the owner now.';
			} else {
				$many[] = $path;
			}
		}
		if ( $many ) {
			$say[] = 'Files and folders that others on the server cannot change any more: ' . count( $many ) . ', such as ' . implode( ', ', self::names( $many ) ) . '.';
		}
		if ( count( $done ) < count( $plan ) ) {
			$say[] = 'Left as they were, because the server did not allow it or they changed in the meantime: ' . ( count( $plan ) - count( $done ) ) . '.';
		}
		$group = static function ( $two ) {
			return 020 === ( $two[0] & ~$two[1] );
		};
		$k     = self::state();
		// Only when this was all of them: what waits for the next time did not come back.
		if ( $many && array_filter( $done, $group ) && count( array_filter( $plan, $group ) ) >= ( isset( $k['many']['group'] ) ? $k['many']['group'] : 0 ) ) {
			update_option( self::STATE, array( 'taken' => time() ) + $k, false );
		}
		return array( 'ok' => true, 'message' => implode( ' ', $say ) . ' The website was tested after it.', 'old' => self::pack( $done ), 'new' => array( 'files' => count( $done ) ) );
	}

	/**
	 * Undo: the old rights, where they are still the ones that GuardNgin gave.
	 *
	 * @param array $old Packed list.
	 * @return array ok, message.
	 */
	public static function undo( $old ) {
		$plan = self::unpack( $old );
		$n    = self::back( $plan );
		if ( ! $n ) {
			return array( 'ok' => false, 'message' => 'These rights were changed again after this fix, or the files are gone. Nothing was put back.' );
		}
		return array( 'ok' => true, 'message' => 'Files and folders that have their old rights again: ' . $n . '.' . ( count( $plan ) > $n ? ' Changed again since then, or gone, so they were left: ' . ( count( $plan ) - $n ) . '.' : '' ) );
	}

	/**
	 * Put old rights back.
	 *
	 * @param array $plan Path => old and new rights.
	 * @return int How many.
	 */
	private static function back( $plan ) {
		$n = 0;
		foreach ( $plan as $path => $two ) {
			$n += self::set( $path, $two[1], $two[0] ) ? 1 : 0;
		}
		return $n;
	}

	/**
	 * The sentence for it.
	 *
	 * @param int $n How many were put back.
	 * @return string
	 */
	private static function say_back( $n ) {
		return $n ? ' So the old rights are back.' : '';
	}

	/**
	 * Change the rights of one file, when they are what they should be before, and look whether the server did it.
	 *
	 * @param string $path Path.
	 * @param int    $from Rights now.
	 * @param int    $to   New rights.
	 * @return bool
	 */
	private static function set( $path, $from, $to ) {
		$s = self::stat( $path );
		if ( ! $s || ! self::is( $s, $from ) ) {
			return false;
		}
		@chmod( self::full( $path ), $to ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		$s = self::stat( $path );
		return $s && self::is( $s, $to );
	}

	/**
	 * Other code has written wp-config.php, with the usual rights of files: it gets the ones from before. Also through a link, because that
	 * code went through it too.
	 *
	 * @param int $mode Rights before, as fileperms() gives them.
	 * @return bool Does it have them now?
	 */
	public static function config_back( $mode ) {
		$is = static function () use ( $mode ) {
			clearstatcache(); // PHP 7.4 remembers the rights from before its own chmod().
			$now = GuardNgin_Sight::ask( 'fileperms', self::full( self::config() ) );
			return $now && ( $now & 0777 ) === ( $mode & 0777 );
		};
		if ( '' === self::config() || $is() ) {
			return '' !== self::config();
		}
		function_exists( 'chmod' ) && @chmod( self::full( self::config() ), $mode & 0777 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		return $is();
	}

	/**
	 * Does it have these rights? Only the right to read, write and open counts: a server can take the other signs away.
	 *
	 * @param array $s    See stat().
	 * @param int   $mode Rights.
	 * @return bool
	 */
	private static function is( $s, $mode ) {
		return ( $s['mode'] & 0777 ) === ( $mode & 0777 );
	}

	/**
	 * Does this folder hand on its group to new files, and would it lose that? A server takes the sign for it away at every
	 * change by somebody who is not in the group, and GuardNgin cannot give it back.
	 *
	 * @param array $s See stat().
	 * @return bool
	 */
	private static function hands_on( $s ) {
		if ( ! ( $s['mode'] & 02000 ) || ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) ) {
			return false;
		}
		$in = self::$groups;
		if ( null === $in ) {
			$in = function_exists( 'posix_getgroups' ) && function_exists( 'posix_getegid' ) ? array_merge( (array) posix_getgroups(), array( posix_getegid() ) ) : array();
		}
		return ! in_array( $s['gid'], $in, true );
	}

	/**
	 * The rights that a file should have. Never more than it has.
	 *
	 * @param string $path   Path.
	 * @param int    $mode   Rights now.
	 * @param bool   $wanted The group writes here on purpose.
	 * @return int
	 */
	public static function less( $path, $mode, $wanted = false ) {
		if ( self::is_config( $path ) ) {
			return $mode & 0640;
		}
		if ( self::is_copy( $path ) ) {
			return $mode & 0600;
		}
		if ( ! ( $mode & 022 ) ) {
			return $mode; // Nearly every file.
		}
		if ( $wanted ) {
			return $mode & ~02;
		}
		// The files of a cache are new every day.
		$cache = '~^' . preg_quote( self::content(), '~' ) . '/(?:' . implode( '|', GuardNgin_Cache_Rule::FOLDERS ) . ')(?:/|$)~';
		return $mode & 02 || ! preg_match( $cache, $path ) ? $mode & ~022 : $mode;
	}

	/**
	 * Does the group write here on purpose? Then a person set it so in wp-config.php, or gave the folder to a group.
	 *
	 * The two constants alone do not say it: WordPress makes them itself, from the rights of index.php.
	 *
	 * @return bool
	 */
	private static function is_group_wanted() {
		foreach ( array_filter( array( '.', self::content() ) ) as $path ) {
			$s = self::stat( $path );
			if ( $s && 02020 === ( $s['mode'] & 02020 ) ) {
				return true;
			}
		}
		$mode = ( defined( 'FS_CHMOD_FILE' ) ? (int) FS_CHMOD_FILE : 0 ) | ( defined( 'FS_CHMOD_DIR' ) ? (int) FS_CHMOD_DIR : 0 );
		$conf = self::full( self::config() );
		// When PHP cannot read it here, nobody knows. Then the group keeps its right.
		return ( $mode & 020 ) && self::config() && ( GuardNgin_Sight::dark( $conf ) || 1 === preg_match( '~define\s*\(\s*[\'"]FS_CHMOD_~', GuardNgin_Sight::text( $conf ) ) );
	}

	/**
	 * Is this folder a backup, or another website?
	 *
	 * @param string $path Path of a folder.
	 * @return bool
	 */
	private static function is_other( $path ) {
		$content = self::content();
		if ( in_array( $path, array( '.', 'wp-admin', 'wp-includes', $content ), true ) ) {
			return false;
		}
		$code = '~^(?:wp-admin|wp-includes|' . preg_quote( $content, '~' ) . '/(?:plugins|mu-plugins|themes))/~';
		return ( ! preg_match( $code, $path ) && preg_match( self::BACKUPS, basename( $path ) ) )
			|| self::full( $path ) === GuardNgin_Tools::updraft_dir()
			// Only the one question: the walk goes into this folder next, and says it when PHP may not enter it.
			|| GuardNgin_Sight::ask( 'is_file', self::full( $path ) . '/wp-load.php' ) || GuardNgin_Sight::ask( 'is_file', self::full( $path ) . '/wp-config.php' );
	}

	/**
	 * Did the group lose its right only some weeks ago?
	 *
	 * @param int $taken Time.
	 * @return bool
	 */
	private static function is_back( $taken ) {
		return $taken > time() - self::DAYS * DAY_IN_SECONDS;
	}

	/**
	 * Folders with the files of WordPress that lie in its main folder, no links.
	 *
	 * @return array
	 */
	private static function roots() {
		return array_values(
			array_filter(
				array( 'wp-admin', 'wp-includes', self::content() ),
				static function ( $dir ) {
					return $dir && GuardNgin_Sight::is_dir( ABSPATH . $dir ) && false === GuardNgin_Sight::ask( 'is_link', ABSPATH . $dir );
				}
			)
		);
	}

	/**
	 * The folder wp-content.
	 *
	 * @return string Path. Empty when it is not in the folder of WordPress.
	 */
	private static function content() {
		return 0 === strpos( WP_CONTENT_DIR, ABSPATH ) ? trim( substr( WP_CONTENT_DIR, strlen( ABSPATH ) ), '/' ) : '';
	}

	/**
	 * Where is the wp-config.php of this website? WordPress looks one folder higher too, when no other WordPress is there.
	 *
	 * @param string $dir Folder of WordPress.
	 * @return string Path. Empty when there is none.
	 */
	public static function config( $dir = ABSPATH ) {
		if ( is_file( $dir . 'wp-config.php' ) ) {
			return 'wp-config.php';
		}
		return @is_file( dirname( $dir ) . '/wp-config.php' ) && ! @is_file( dirname( $dir ) . '/wp-settings.php' ) ? '../wp-config.php' : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	/**
	 * Is it the wp-config.php of this website? For any other name the disk is not asked.
	 *
	 * @param string $path Path from the folder of WordPress.
	 * @return bool
	 */
	private static function is_config( $path ) {
		return in_array( $path, array( 'wp-config.php', '../wp-config.php' ), true ) && self::config() === $path;
	}

	/**
	 * Copies of wp-config.php that All-In-One Security made.
	 *
	 * @return array Paths.
	 */
	public static function copies() {
		$dir = self::content();
		$out = array();
		foreach ( $dir ? GuardNgin_Sight::glob( ABSPATH . $dir . '/aiowps_backups/*wp-config.php*' ) : array() as $file ) {
			$out[] = substr( $file, strlen( ABSPATH ) );
		}
		return $out;
	}

	/**
	 * Is it one of these copies?
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private static function is_copy( $path ) {
		return dirname( $path ) === self::content() . '/aiowps_backups' && false !== strpos( basename( $path ), 'wp-config.php' );
	}

	/**
	 * The first names of a list, for a person.
	 *
	 * @param array $paths Paths.
	 * @return array At most three.
	 */
	private static function names( $paths ) {
		return array_map(
			static function ( $path ) {
				return '.' === $path ? 'the main folder' : (string) $path;
			},
			array_slice( $paths, 0, 3 )
		);
	}

	/**
	 * Full path.
	 *
	 * @param string $path Path from the folder of WordPress.
	 * @return string
	 */
	private static function full( $path ) {
		return 0 === strpos( $path, '../' ) ? dirname( ABSPATH ) . substr( $path, 2 ) : ABSPATH . ( '.' === $path ? '' : $path );
	}

	/**
	 * Rights and owner of a file or folder, as they are now.
	 *
	 * @param string $path Path.
	 * @return array|null mode, uid, gid, dir. Null for a link, for anything else that is no file, and when it is gone.
	 */
	public static function stat( $path ) {
		$full = rtrim( self::full( $path ), '/' );
		clearstatcache( true, $full );
		$s = GuardNgin_Sight::ask( 'lstat', $full );
		return $s ? self::short( $s ) : null;
	}

	/**
	 * What of it matters here.
	 *
	 * @param array $s As lstat().
	 * @return array|null See stat().
	 */
	private static function short( $s ) {
		if ( ! in_array( $s['mode'] & 0170000, array( 0100000, 0040000 ), true ) ) {
			return null;
		}
		return array( 'mode' => $s['mode'] & 07777, 'uid' => $s['uid'], 'gid' => $s['gid'], 'dir' => 0040000 === ( $s['mode'] & 0170000 ) );
	}

	/**
	 * User number of the owner of the website.
	 *
	 * @return int|null
	 */
	private static function owner() {
		$s = self::config() ? self::stat( self::config() ) : null;
		return $s ? $s['uid'] : null;
	}

	/**
	 * Ask the website as which user its PHP runs.
	 *
	 * @return array|null See me(). Null = no answer.
	 */
	public static function who() {
		if ( GuardNgin_Site::readonly() ) {
			return null;
		}
		GuardNgin_Runner::load( 'php' );
		$v = GuardNgin_Check_Php::ask();
		return isset( $v['rights']['uid'] ) ? $v['rights'] : null;
	}

	/**
	 * Does PHP run as the owner of the files?
	 *
	 * @param array|null $who Answer of who().
	 * @return string own, other, or empty = nobody knows.
	 */
	public static function by( $who ) {
		$owner = self::owner();
		if ( ! $who || null === $owner || empty( $who['config'] ) || '\\' === DIRECTORY_SEPARATOR ) {
			return '';
		}
		return $who['uid'] === $owner ? 'own' : 'other';
	}

	/**
	 * The answer of the website: user number of this PHP, and can it open wp-config.php? Saved code would run without that.
	 *
	 * @return array uid (null = not known), config.
	 */
	public static function me() {
		$uid = null;
		if ( function_exists( 'posix_geteuid' ) ) {
			$uid = posix_geteuid();
		} else {
			// Some servers do not have it. Then a new file says it.
			$file = GuardNgin_Sight::ask( 'tempnam', get_temp_dir(), 'gn-' );
			$s    = $file ? GuardNgin_Sight::ask( 'stat', $file ) : false;
			$uid  = $s ? $s['uid'] : null;
			$file && @unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
		$conf = self::config() ? GuardNgin_Sight::ask( 'fopen', self::full( self::config() ), 'r' ) : false;
		$read = $conf && false !== fgetc( $conf );
		$conf && fclose( $conf ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return array( 'uid' => $uid, 'config' => $read );
	}

	/**
	 * A short form of a list, for an option: folder => rights => names, with "/" between the names.
	 *
	 * @param array $list Path => rights, or old and new rights.
	 * @return array
	 */
	public static function pack( $list ) {
		$out = array();
		foreach ( $list as $path => $mode ) {
			// Not basename(): it can lose letters that are not English.
			$cut = strrpos( $path, '/' );
			$out[ false === $cut ? '.' : substr( $path, 0, $cut ) ][ implode( '>', array_map( 'decoct', (array) $mode ) ) ][] = false === $cut ? $path : substr( $path, $cut + 1 );
		}
		foreach ( $out as $dir => $modes ) {
			foreach ( $modes as $mode => $names ) {
				$out[ $dir ][ $mode ] = implode( '/', $names );
			}
		}
		return $out;
	}

	/**
	 * The list again.
	 *
	 * @param array $short Short form.
	 * @return array
	 */
	public static function unpack( $short ) {
		$out = array();
		foreach ( (array) $short as $dir => $modes ) {
			foreach ( $modes as $mode => $names ) {
				$two = array_map( 'octdec', explode( '>', (string) $mode ) );
				foreach ( explode( '/', $names ) as $name ) {
					$out[ '.' === $dir ? $name : $dir . '/' . $name ] = isset( $two[1] ) ? $two : $two[0];
				}
			}
		}
		return $out;
	}

	/**
	 * What the last check found.
	 *
	 * @return array
	 */
	private static function state() {
		$k = get_option( self::STATE, array() );
		return is_array( $k ) ? $k : array();
	}
}
