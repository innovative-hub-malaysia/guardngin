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

/**
 * Class GuardNgin_Tidy
 */
class GuardNgin_Tidy {

	/** Option: folder => sum of the .htaccess that was tested. Another file is another test. */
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

	/** A larger table is changed by a person at a quiet hour: the website waits for it as long as it takes. */
	const LARGE = 50 * MB_IN_BYTES;

	/** So many seconds for the tables of one night. */
	const NIGHT = 10;

	/** Seconds between two questions. Only the tests change it. @var float */
	public static $pause = 1.0;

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
		return in_array( $name, array( 'index.php', 'index.html', '.htaccess' ), true ) || 0 === strpos( $name, self::PROBE );
	}

	/**
	 * Is it known that nobody can open this folder? Only after a test, and only while the file is the same.
	 *
	 * @param string $name Name in FOLDERS.
	 * @return bool
	 */
	public static function is_closed( $name ) {
		$known = get_option( self::CLOSED );
		$file  = self::path( $name ) . '/.htaccess';
		return is_array( $known ) && ! empty( $known[ $name ] ) && ( is_file( $file ) ? md5_file( $file ) : 'none' ) === $known[ $name ];
	}

	/**
	 * Is a plugin that works with this folder still installed? Also when it is switched off, or its folder has a longer name.
	 *
	 * @param string $name Name in FOLDERS.
	 * @return bool
	 */
	public static function in_use( $name ) {
		foreach ( self::FOLDERS[ $name ] as $plugin ) {
			if ( glob( WP_PLUGIN_DIR . '/' . $plugin . '*' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Close the folders whose plugin is gone. Each one is tested on the website.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function close() {
		$done = array();
		$no   = array();
		$wait = false;
		foreach ( array_keys( self::FOLDERS ) as $name ) {
			if ( ! is_dir( self::path( $name ) ) || is_link( self::path( $name ) ) || self::is_closed( $name ) || self::in_use( $name ) ) {
				continue;
			}
			$r = self::close_one( $name );
			if ( '' === $r['why'] ) {
				$done[ $name ] = $r['new'];
				continue;
			}
			$no[] = 'uploads/' . $name . ': ' . $r['why'];
			$wait = $wait || $r['unsure'];
		}
		$say = array();
		if ( $done ) {
			$say[] = 'Nobody can open the files of visitors from outside any more: uploads/' . implode( ', uploads/', array_keys( $done ) ) . '. Tested on the website. No file was deleted.';
		}
		if ( $no ) {
			$say[] = 'Not closed: ' . implode( ' ', $no );
		}
		$new = array_keys( array_filter( $done ) );
		return array( 'ok' => (bool) $done, 'message' => $say ? implode( ' ', $say ) : 'There is no folder to close.' ) + ( $new ? array( 'old' => array(), 'new' => array( 'folders' => $new ) ) : array() ) + ( $wait ? array( 'later' => true ) : array() );
	}

	/**
	 * Close one folder.
	 *
	 * @param string $name Name in FOLDERS.
	 * @return array why (empty = closed), new (a file was written), unsure (no answer, so it is tried again).
	 */
	private static function close_one( $name ) {
		$dir  = self::path( $name );
		$file = $dir . '/.htaccess';
		$no   = static function ( $why, $unsure = false ) {
			return array( 'why' => $why, 'new' => false, 'unsure' => $unsure );
		};
		foreach ( (array) glob( $dir . '/' . self::PROBE . '*' ) as $old ) {
			wp_delete_file( $old ); // PHP stopped during an earlier test.
		}
		$word  = strtolower( wp_generate_password( 20, false ) );
		$probe = self::PROBE . strtolower( wp_generate_password( 12, false ) ) . '.pdf'; // As most files of visitors: some rules are only for one ending.
		if ( strlen( $word ) !== @file_put_contents( $dir . '/' . $probe, $word ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
			is_file( $dir . '/' . $probe ) && wp_delete_file( $dir . '/' . $probe );
			return $no( 'WordPress may not write there.' );
		}
		try {
			$had  = is_file( $file );
			$mine = $had && self::DENY === file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$is   = self::opens( $name, $probe, $word );
			if ( false === $is ) {
				self::know( $name, $had ? md5_file( $file ) : 'none' );
				return array( 'why' => '', 'new' => $mine, 'unsure' => false );
			}
			if ( $had && ! $mine ) {
				return $no( null === $is ? 'the website gave no clear answer.' : 'there is a .htaccess of somebody else, and it does not close the folder. GuardNgin does not change it.', null === $is );
			}
			if ( null === $is && ! $mine ) {
				return $no( 'the website gave no clear answer.', true );
			}
			if ( ! $mine && strlen( self::DENY ) !== @file_put_contents( $file, self::DENY, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
				is_file( $file ) && wp_delete_file( $file );
				return $no( 'WordPress may not write there.' );
			}
			$was = true === $is;
			$end = microtime( true ) + self::WAIT * self::$pause;
			do {
				$is = self::opens( $name, $probe, $word, $was );
				if ( false === $is ) {
					self::know( $name, md5_file( $file ) );
					return array( 'why' => '', 'new' => true, 'unsure' => false );
				}
				usleep( (int) ( self::$pause * 1000000 ) );
			} while ( microtime( true ) < $end );
			wp_delete_file( $file );
			return null === $is ? $no( 'with the new rule the website gave no clear answer, so it was taken out again.', true ) : $no( 'this server does not follow the rule, so it was taken out again. Ask the hosting company to close the folder.' );
		} finally {
			wp_delete_file( $dir . '/' . $probe );
		}
	}

	/**
	 * Can a visitor open a file in this folder? Asked with the test file, never with a file of a visitor.
	 *
	 * @param string $name  Name in FOLDERS.
	 * @param string $probe Test file.
	 * @param string $word  What is in it.
	 * @param bool   $was   It opened a moment ago. Only then "not found" means closed: some servers say that instead of "forbidden".
	 * @return bool|null Null when it cannot be said: no answer, or an error of the server.
	 */
	private static function opens( $name, $probe, $word, $was = false ) {
		$r = GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), content_url( 'uploads/' . $name . '/' . $probe ) ), array( 'timeout' => 5, 'redirection' => 1 ) );
		if ( false !== strpos( $r['body'], $word ) ) {
			return true;
		}
		return in_array( $r['code'], array( 401, 403 ), true ) || ( $was && in_array( $r['code'], array( 404, 410 ), true ) ) ? false : null;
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
			$known[ $name ] = $sum;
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
		$left = array();
		foreach ( array_intersect( (array) $names, array_keys( self::FOLDERS ) ) as $name ) {
			$file = self::path( $name ) . '/.htaccess';
			if ( is_file( $file ) && self::DENY === file_get_contents( $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				wp_delete_file( $file );
				clearstatcache( true, $file );
			}
			if ( is_file( $file ) ) {
				$left[] = 'uploads/' . $name;
			} else {
				self::know( $name, '' );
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
				if ( $f->isFile() && ! $f->isLink() && max( $f->getMTime(), $f->getCTime() ) < $now - DAY_IN_SECONDS ) {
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
		foreach ( self::downloads( $home, $now ) as $file => $s ) {
			wp_delete_file( $file );
			clearstatcache( true, $file );
			if ( ! file_exists( $file ) ) {
				++$n;
				$size += $s;
			}
		}
		return array( 'ok' => (bool) $n, 'message' => $n ? 'Deleted ' . $n . ' old downloads in the home folder, ' . GuardNgin_Tools::mb( $size ) . '. They were copies of plugins and WordPress from maintenance work.' : 'No file could be deleted. Another user of the server may own them.' );
	}

	// ---------------------------------------------------------------- Tables.

	/**
	 * Tables of the old type MyISAM, and which of them GuardNgin changes.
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
			if ( 'MyISAM' === $r->Engine ) {
				$old[ $r->Name ] = (int) $r->Data_length + (int) $r->Index_length;
			}
		}
		if ( ! $old ) {
			return array( 'change' => array(), 'stay' => array() );
		}
		asort( $old );
		$can   = in_array( strtoupper( (string) $wpdb->get_var( "SELECT SUPPORT FROM information_schema.ENGINES WHERE ENGINE = 'InnoDB'" ) ), array( 'YES', 'DEFAULT' ), true );
		$text  = (array) $wpdb->get_col( "SELECT DISTINCT TABLE_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_TYPE = 'FULLTEXT'" );
		$ask   = (bool) $wpdb->last_error;
		$known = get_option( self::STAYS );
		$out   = array( 'change' => array(), 'stay' => array() );
		foreach ( $old as $name => $size ) {
			if ( ! $can ) {
				$why = 'this server has no InnoDB';
			} elseif ( $ask || in_array( $name, $text, true ) ) {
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
			GuardNgin_Runner::load( 'backup' );
			$backup = GuardNgin_Check_Backup::last_complete();
		}
		if ( $backup < time() - 40 * DAY_IN_SECONDS ) {
			return array( 'ok' => false, 'message' => 'No complete backup of the last 40 days, so no table was changed.', 'later' => true );
		}
		$list = self::tables()['change'];
		$r    = self::turn( $list, 'InnoDB', self::NIGHT );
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
	 * Undo: change them back.
	 *
	 * @param array $names Tables.
	 * @return array ok, message.
	 */
	public static function to_myisam( $names ) {
		global $wpdb;
		$list = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ) ) as $row ) {
			if ( 'InnoDB' === $row->Engine && in_array( $row->Name, (array) $names, true ) ) {
				$list[] = $row->Name;
			}
		}
		$r    = self::turn( $list, 'MyISAM', 2 * self::NIGHT );
		$left = count( $list ) - count( $r['done'] );
		return $left
			? array( 'ok' => false, 'message' => 'Changed back: ' . count( $r['done'] ) . '. Still InnoDB: ' . $left . '. Try it again.' . ( $r['failed'] ? ' The database said: ' . current( $r['failed'] ) : '' ) )
			: array( 'ok' => true, 'message' => 'The tables have the old type again.' );
	}

	/**
	 * Give tables another type.
	 *
	 * @param array  $names   Tables, from the database itself.
	 * @param string $type    InnoDB or MyISAM.
	 * @param int    $seconds Start no table after so many seconds.
	 * @return array done = names, failed = name => what the database said. A table that was busy is in neither.
	 */
	private static function turn( $names, $type, $seconds ) {
		global $wpdb;
		$out  = array( 'done' => array(), 'failed' => array() );
		$end  = microtime( true ) + $seconds;
		$loud = $wpdb->suppress_errors( true );
		// Somebody works with the table for a long time: give up soon. Everybody else would have to wait behind this.
		$wpdb->query( 'SET SESSION lock_wait_timeout = 5' );
		try {
			foreach ( $names as $name ) {
				if ( microtime( true ) >= $end ) {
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
