<?php
/**
 * lane deletions-safe: the way back while a plugin or theme is being deleted.
 *
 * Its folder is moved aside, the pages are tested, and only then it is deleted. That takes several requests. When the website needs the
 * folder after all, and the code that loads it does not look first whether it is there, every request ends before WordPress is loaded:
 * wp-cron too, so the next step of the clean-up would never come. For this time the guard of the updates is at its place, see guard.php.
 * It brings the folder back at the end of the first request that breaks, without GuardNgin. Then the clean-up puts back everything else.
 *
 * What runs before WordPress can load the guard, such as wp-config.php, is only protected by the search, see GuardNgin_Goes_Use::find().
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/guard.php';

/**
 * Class GuardNgin_Clean_Guard
 */
class GuardNgin_Clean_Guard {

	/**
	 * In the request that updates GuardNgin itself, the guard in wp-content can be the one of the version before, and it was there first.
	 *
	 * @return bool
	 */
	private static function knows() {
		return class_exists( 'GuardNgin_Guard', false ) && method_exists( 'GuardNgin_Guard', 'away' );
	}

	/**
	 * Can the way back work here?
	 *
	 * @return string Reason why not, to stand behind "because". Empty = it can.
	 */
	public static function blocked() {
		if ( ! self::knows() ) {
			return 'another update is not finished';
		}
		GuardNgin_Way_Home::load();
		return GuardNgin_Window::general();
	}

	/**
	 * Right before the first folder is moved. Can be done again.
	 *
	 * @param string $key    Key of the job.
	 * @param array  $things List of: where it will be, where it is.
	 * @return bool Is the guard at its place? The door is held then, until free().
	 */
	public static function on( $key, $things ) {
		GuardNgin_Way_Home::load();
		$dir = GuardNgin_Clean_Files::place();
		if ( '' !== self::blocked() || ! $dir || ! GuardNgin_Guard::hold( 'clean', true ) ) {
			return false;
		}
		$text = GuardNgin_Guard::HEAD . wp_json_encode( array( 'id' => $key, 'time' => time(), 'things' => $things ) );
		$file = $dir . '/away.php';
		is_file( $dir . '/fresh' ) && @unlink( $dir . '/fresh' ); // phpcs:ignore WordPress
		$ok   = strlen( $text ) === @file_put_contents( $file . '.new', $text ) && rename( $file . '.new', $file ); // phpcs:ignore WordPress
		$is   = $ok ? GuardNgin_Guard::away() : null;
		if ( ! $is || $key !== $is['id'] || ! GuardNgin_Window::put_guard() ) {
			self::free();
			return false;
		}
		// PHP would go on with what it has in its memory, and the pages would look good until it forgets that.
		foreach ( GuardNgin_Sight::can( 'opcache_invalidate' ) ? $things : array() as $t ) {
			$all = is_dir( $t[1] ) ? GuardNgin_Clean_Files::paths( $t[1] ) : array( '' => false );
			foreach ( is_array( $all ) ? $all : array() as $name => $is_dir ) {
				$one = '' === (string) $name ? $t[1] : $t[1] . '/' . $name;
				$is_dir || '.php' !== strtolower( substr( $one, -4 ) ) || @opcache_invalidate( $one, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a hosting company can forbid it.
			}
			@opcache_invalidate( GuardNgin_Window::guard(), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		return true;
	}

	/** Nobody brings a folder back while this request holds the door. @return bool */
	public static function hold() {
		return ! self::knows() || ! is_file( WP_CONTENT_DIR . GuardNgin_Guard::CLEAN . '/door' ) || GuardNgin_Guard::hold( 'clean', true );
	}

	/** The folder has changed its place. */
	public static function free() {
		GuardNgin_Guard::release( 'clean' );
	}

	/**
	 * Was the guard asked by the website, and does PHP use nothing of the folder any more that it still had in its memory?
	 *
	 * @return bool
	 */
	public static function is_fresh() {
		return ! self::knows() || GuardNgin_Sight::is_file( WP_CONTENT_DIR . GuardNgin_Guard::CLEAN . '/fresh' );
	}

	/**
	 * Has the guard brought the folder back?
	 *
	 * @param string $key Key of the job.
	 * @return bool
	 */
	public static function is_home( $key ) {
		$is = self::knows() ? GuardNgin_Guard::away( 'home' ) : null;
		return $is && $key === $is['id'];
	}

	/**
	 * Did it come back only because nobody worked on it any more?
	 *
	 * @return bool
	 */
	public static function is_old() {
		$is = self::knows() && class_exists( 'GuardNgin_Guard', false ) && defined( 'GuardNgin_Guard::STALE' ) ? GuardNgin_Guard::away( 'home' ) : null;
		return $is && $is['time'] < time() - GuardNgin_Guard::STALE;
	}

	/**
	 * The tests are over, or everything is back. The guard goes.
	 *
	 * @param string $key  Key of the job.
	 * @param bool   $done Is everything back? Else the folder is deleted now, and that may not be when the guard has brought it back.
	 * @return bool False = it is back.
	 */
	public static function off( $key, $done = false ) {
		if ( ! self::knows() ) {
			return $done || ! is_file( WP_CONTENT_DIR . '/guardngin/clean/home.php' );
		}
		$dir = WP_CONTENT_DIR . GuardNgin_Guard::CLEAN;
		if ( ! self::hold() || ( ! $done && self::is_home( $key ) ) ) {
			self::free();
			return false;
		}
		$ok = true;
		foreach ( array( 'away.php.new', 'away.php', 'home.php', 'fresh' ) as $name ) {
			$ok = ( ! is_file( $dir . '/' . $name ) || @unlink( $dir . '/' . $name ) ) && $ok; // phpcs:ignore WordPress
		}
		GuardNgin_Way_Home::load();
		$ok && GuardNgin_Window::free_guard();
		self::free();
		$ok && is_file( $dir . '/door' ) && @unlink( $dir . '/door' ); // phpcs:ignore WordPress
		return $ok;
	}
}
