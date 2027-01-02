<?php
/**
 * One check at a time. The lock is one row in the options table, written so that only one process can win.
 *
 * It has an end time: a process that was killed cannot block the checks for ever.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

// Loaded late: in the request that updates GuardNgin itself, the version of before has started and does not know it.
require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Lock
 */
class GuardNgin_Lock {

	const NAME    = 'guardngin_lock';
	const SECONDS = 90;

	/** lane quiet-wait: the row of turn(). */
	const TURN = 'guardngin_turn';

	/**
	 * The open file of pool(), while this website has it.
	 *
	 * @var resource|null
	 */
	private static $pool = null;

	/**
	 * See is_mine().
	 *
	 * @var bool
	 */
	private static $mine = false;

	/**
	 * The lock of take() in this request. Not $mine: that one belongs to pool(). // lane 157
	 *
	 * @var string
	 */
	private static $held = '';

	/**
	 * lane at-once: what take() gave back => what the row says now, see renew().
	 *
	 * @var array
	 */
	private static $now = array();

	/**
	 * When the row got its time.
	 *
	 * @var int
	 */
	private static $since = 0;

	/** So many seconds at least between two renew(). */
	const RENEW = 15;

	/**
	 * Folder for this file. Only the tests change it. Null = the one for temporary files of the server.
	 *
	 * @var string|null
	 */
	public static $folder = null;

	/**
	 * Try to get the lock.
	 *
	 * @return string Value to give back, or empty when another process has it.
	 */
	public static function take() {
		return (string) GuardNgin_Quiet::run(
			static function () {
				return self::get();
			}
		);
	}

	/**
	 * See take().
	 *
	 * @return string
	 */
	private static function get() {
		$mine = self::row( self::NAME, self::SECONDS );
		return $mine ? self::got( $mine ) : ''; // lane 157
	}

	/**
	 * Write a row that only one process can have.
	 *
	 * @param string $name    Name of the row.
	 * @param int    $seconds After this time another one can take it over.
	 * @return string Its value, or empty: another process has it.
	 */
	private static function row( $name, $seconds ) {
		global $wpdb;
		$mine = ( time() + $seconds ) . '|' . wp_generate_password( 20, false );
		if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $mine ) ) ) {
			return $mine;
		}
		$old = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", $name ) );
		if ( (int) $old >= time() ) {
			return '';
		}
		// Expired. The old value in the condition lets only one process take it over.
		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->options SET option_value = %s WHERE option_name = %s AND option_value = %s", $mine, $name, $old ) ) ? $mine : '';
	}

	/**
	 * lane quiet-wait: only one request at a time may sleep until the next call, see GuardNgin_Schedule::slowly().
	 *
	 * @param int $seconds So long it will sleep. When PHP is killed in it, another one can have the turn soon after that.
	 * @return string Value for has_turn(), or empty: another request sleeps.
	 */
	public static function turn( $seconds ) {
		return (string) GuardNgin_Quiet::run(
			static function () use ( $seconds ) {
				return self::row( self::TURN, $seconds + 10 );
			}
		);
	}

	/**
	 * Does this request still have the turn? A request that calls at once ends it, see end_turn().
	 *
	 * @param string $mine Value of turn().
	 * @return bool
	 */
	public static function has_turn( $mine ) {
		global $wpdb;
		return $mine === (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", self::TURN ) );
	}

	/** The one who sleeps, if there is one, has no turn any more, and leaves without a call. */
	public static function end_turn() {
		GuardNgin_Quiet::run(
			static function () {
				global $wpdb;
				$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name = %s", self::TURN ) );
			}
		);
	}

	/**
	 * The row is ours. But while an update is open, nobody else works, also when it needs longer than SECONDS: when it is taken back, its
	 * copy of the database comes back. // lane 157, as in 1.7.0
	 *
	 * The row first, then the look. The update does it the other way round, see GuardNgin_Window::open(). So one of the two always
	 * sees the other one.
	 *
	 * @param string $mine Value.
	 * @return string See take().
	 */
	private static function got( $mine ) {
		if ( self::updating() ) {
			self::give( $mine );
			return '';
		}
		self::$held  = $mine;
		self::$now   = array( $mine => $mine );
		self::$since = time();
		return self::shutdown( $mine );
	}

	/**
	 * lane at-once: whoever still works keeps the lock for SECONDS more. For every place that is often passed: it asks the database once in
	 * RENEW seconds at most. When another request has taken it over, it stays with that one.
	 */
	public static function renew() {
		if ( '' === self::$held || time() - self::$since < self::RENEW ) {
			return;
		}
		self::$since = time();
		GuardNgin_Quiet::run(
			static function () {
				global $wpdb;
				$new = ( time() + self::SECONDS ) . strstr( self::$held, '|' );
				if ( 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->options SET option_value = %s WHERE option_name = %s AND option_value = %s", $new, self::NAME, self::$held ) ) ) {
					self::$now[ key( self::$now ) ] = $new;
					self::$held                     = $new;
				}
			}
		);
	}

	/**
	 * Is an update open in another request? That one holds a file as long as it lives, see guard.php. // lane 157
	 *
	 * @return bool
	 */
	private static function updating() {
		$file = WP_CONTENT_DIR . '/guardngin/update/lock';
		$h    = function_exists( 'flock' ) && is_file( $file ) ? @fopen( $file, 'r+' ) : false; // phpcs:ignore WordPress
		if ( ! $h ) {
			return false;
		}
		$free = flock( $h, LOCK_EX | LOCK_NB );
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		// This request can hold it itself: it has brought the old version back after a kill.
		return ! $free && ! ( class_exists( 'GuardNgin_Guard', false ) && GuardNgin_Guard::hold( 'lock' ) );
	}

	/**
	 * Has another request the lock now? An update can prepare for longer than SECONDS, and then the lock is not its own any more.
	 * // lane 157
	 *
	 * @return bool
	 */
	public static function other() {
		global $wpdb;
		$now = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", self::NAME ) );
		return (int) $now >= time() && $now !== self::$held;
	}

	/**
	 * Give the lock back. Does nothing when another process took it over.
	 *
	 * @param string $mine Value of take().
	 */
	public static function give( $mine ) {
		if ( $mine ) {
			if ( isset( self::$now[ $mine ] ) ) { // lane at-once: the same lock, with a later time.
				$mine       = self::$now[ $mine ];
				self::$now  = array();
				self::$held = '';
			}
			GuardNgin_Quiet::run(
				static function () use ( $mine ) {
					global $wpdb;
					$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name = %s AND option_value = %s", self::NAME, $mine ) );
				}
			);
		}
	}

	/**
	 * Give it back too when PHP stops with an error.
	 *
	 * @param string $mine Value.
	 * @return string The same value.
	 */
	private static function shutdown( $mine ) {
		register_shutdown_function( array( __CLASS__, 'give' ), $mine );
		return $mine;
	}

	/**
	 * One website at a time on this server, among those that run as the same user. The file is in the folder for temporary
	 * files, so all of them see it. It has no name of a website in it. When PHP stops, the server takes the lock away.
	 *
	 * @return bool|null True = this website has it now, false = another request has it, see is_mine(), null = it cannot be
	 *                   made here.
	 */
	public static function pool() {
		if ( self::$pool ) {
			return true;
		}
		self::$mine = false;
		foreach ( array( 'flock', 'fopen', 'fstat', 'lstat', 'sys_get_temp_dir' ) as $name ) {
			if ( ! function_exists( $name ) ) {
				return null;
			}
		}
		// Again when the file was replaced or deleted in this moment.
		for ( $n = 0; $n < 3; $n++ ) {
			$is = self::open();
			if ( '' !== $is ) {
				return $is;
			}
		}
		return null;
	}

	/**
	 * Where the file is.
	 *
	 * @return array Path, and the user.
	 */
	private static function file() {
		$user = function_exists( 'posix_geteuid' ) ? posix_geteuid() : (int) ( function_exists( 'getmyuid' ) ? getmyuid() : 0 );
		return array( rtrim( null === self::$folder ? (string) sys_get_temp_dir() : self::$folder, '/\\' ) . '/guardngin-' . $user . '.lock', $user );
	}

	/**
	 * Open the file and lock it.
	 *
	 * @return bool|string|null See pool(). Empty = try again.
	 */
	private static function open() {
		list( $file, $user ) = self::file();
		// phpcs:disable WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- the folder can be closed for PHP, and WordPress has no lock for files.
		// Whoever can read a file can also lock it, for as long as they want. So it is closed for others from the first moment.
		$mask = function_exists( 'umask' ) ? umask( 0077 ) : null;
		clearstatcache( true, $file );
		$f = @is_link( $file ) ? false : @fopen( $file, 'c+b' );
		null === $mask || umask( $mask );
		$is = $f ? fstat( $f ) : false;
		// Everybody on the server can write in this folder: only a real file of this user counts.
		if ( ! $is || $is['nlink'] > 1 || ( function_exists( 'posix_geteuid' ) && $is['uid'] !== $user ) ) {
			$f && fclose( $f );
			return null;
		}
		$open = $is['mode'] & 0077;
		$busy = 0;
		$got  = ! $open && @flock( $f, LOCK_EX | LOCK_NB, $busy );
		clearstatcache( true, $file );
		$name = @lstat( $file );
		if ( ! $name || $is['ino'] !== $name['ino'] || $is['dev'] !== $name['dev'] ) {
			fclose( $f );
			return '';
		}
		if ( $open ) {
			// Somebody can have it open already, and stricter rights do not end that. So it is replaced by a new one.
			fclose( $f );
			return @unlink( $file ) ? '' : null;
		}
		$text = explode( '|', (string) fread( $f, 200 ) );
		$mine = isset( $text[1] ) && self::me() === $text[1];
		if ( ! $got ) {
			self::$mine = $busy && $mine;
			fclose( $f );
			return $busy ? false : null;
		}
		if ( isset( $text[1] ) && ! $mine && (int) $text[0] > time() && (int) $text[0] <= time() + MINUTE_IN_SECONDS ) {
			// The next part of that website comes in a moment.
			fclose( $f );
			return false;
		}
		// phpcs:enable
		self::$pool = $f;
		// So that another request of this website sees who has it.
		self::write( 0 );
		return true;
	}

	/**
	 * Write into the file which website has it.
	 *
	 * @param int $until It is kept for this website until then. 0 = only while it is locked.
	 */
	private static function write( $until ) {
		// Always of the same length: whoever reads it meanwhile never finds half of it.
		rewind( self::$pool );
		fwrite( self::$pool, sprintf( '%010d|%s', $until, self::me() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * pool() said no: is it another request of this same website that has it?
	 *
	 * @return bool
	 */
	public static function is_mine() {
		return self::$mine;
	}

	/**
	 * GuardNgin is deleted here: the file goes too, unless another website needs it at this moment. That one deletes it later, or
	 * it stays: it has only one line, without a name.
	 */
	public static function remove() {
		if ( ! function_exists( 'sys_get_temp_dir' ) || ( ! self::$pool && ! is_file( self::file()[0] ) ) || ! self::pool() ) {
			return;
		}
		// It is ours, and we have it. Who waits for it takes a new one.
		@unlink( self::file()[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- the folder can be closed for PHP.
		fclose( self::$pool ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		self::$pool = null;
	}

	/**
	 * Does this website have it?
	 *
	 * @return bool
	 */
	public static function pooled() {
		return (bool) self::$pool;
	}

	/**
	 * Give it back.
	 *
	 * @param int $seconds Keep it for this website so long, because its next part comes at once.
	 */
	public static function leave_pool( $seconds = 0 ) {
		if ( ! self::$pool ) {
			return;
		}
		if ( $seconds ) {
			self::write( time() + $seconds );
		} else {
			ftruncate( self::$pool, 0 );
		}
		fclose( self::$pool ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		self::$pool = null;
	}

	/**
	 * This website, so that nobody can read its name from it.
	 *
	 * @return string
	 */
	private static function me() {
		return substr( hash_hmac( 'sha256', home_url(), wp_salt() ), 0, 20 );
	}

	/** lane at-once: what alone() says. */
	const BUSY = 'GuardNgin works on another repair at this moment.';

	/**
	 * The open file of alone().
	 *
	 * @var resource|null
	 */
	private static $alone = null;

	/**
	 * How many alone() are in each other in this request.
	 *
	 * @var int
	 */
	private static $deep = 0;

	/**
	 * lane at-once: one repair that writes a rule and proves it, and no second one beside it. The row of take() ends after SECONDS, and some
	 * ways come here without it. Then the second one takes the unproven rule of the first one for its own.
	 *
	 * The file stays open until the work is done, or until PHP ends: what has to go back at shutdown goes back before that. When PHP is
	 * killed, the server gives the lock back. Where the server has no such lock, the work is done without it.
	 *
	 * @param callable $do   Work. It can call this again.
	 * @param mixed    $busy Answer when another request is at work.
	 * @return mixed What $do gives back, or $busy.
	 */
	public static function alone( $do, $busy ) {
		if ( ! self::$deep && ! self::lone() ) {
			return $busy;
		}
		++self::$deep;
		try {
			return $do();
		} finally {
			if ( ! --self::$deep && self::$alone ) {
				fclose( self::$alone ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				self::$alone = null;
			}
		}
	}

	/**
	 * Take the file of alone().
	 *
	 * @return bool False = another request has it. True also when there is no such lock here.
	 */
	private static function lone() {
		if ( self::$alone ) {
			return true; // exit() or an error in the work: this is the shutdown of the same request.
		}
		$dir  = WP_CONTENT_DIR . '/guardngin';
		$file = $dir . '/repair.lock';
		if ( ! function_exists( 'flock' ) || ! function_exists( 'fopen' ) ) {
			return true;
		}
		wp_mkdir_p( $dir ); // It says no when another request makes the folder at the same moment. So only the folder itself counts.
		clearstatcache( true, $dir );
		if ( ! is_dir( $dir ) || is_link( $dir ) || is_link( $file ) ) {
			return true;
		}
		$h = @fopen( $file, 'ce' ); // phpcs:ignore WordPress -- e: a program that PHP starts does not keep the lock.
		if ( ! $h ) {
			return true;
		}
		$busy = 0;
		if ( flock( $h, LOCK_EX | LOCK_NB, $busy ) ) {
			self::$alone = $h;
			return true;
		}
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return ! $busy;
	}

	/**
	 * Another repair is at work: the answer of one that has not begun.
	 *
	 * @return array ok, message, later, unsure.
	 */
	public static function busy() {
		return array( 'ok' => false, 'message' => self::BUSY . ' Nothing was changed. GuardNgin tries it again later.', 'later' => true, 'unsure' => true );
	}

	/**
	 * The same for Undo.
	 *
	 * @return array ok, message.
	 */
	public static function busy_undo() {
		return array( 'ok' => false, 'message' => self::BUSY . ' Nothing was changed. Try again in a moment.' );
	}

	/**
	 * The same for the test of a change that is there already: its line in History stays open, and the test follows.
	 *
	 * @return array ok, message, waits.
	 */
	public static function busy_test() {
		return array( 'ok' => true, 'message' => self::BUSY . ' The test of this change follows in some minutes.', 'waits' => 2 * MINUTE_IN_SECONDS );
	}

	/**
	 * Read an option again from the database: another process may have changed it.
	 *
	 * @param string $name Option.
	 * @param mixed  $none Value when it does not exist.
	 * @return mixed
	 */
	public static function fresh( $name, $none = false ) {
		wp_cache_delete( $name, 'options' );
		$all = wp_cache_get( 'alloptions', 'options' );
		if ( is_array( $all ) && isset( $all[ $name ] ) ) {
			// It was loaded at the start, in one piece with many others.
			wp_cache_delete( 'alloptions', 'options' );
		}
		$not = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $not ) && isset( $not[ $name ] ) ) {
			unset( $not[ $name ] );
			wp_cache_set( 'notoptions', $not, 'options' );
		}
		return get_option( $name, $none );
	}
}
