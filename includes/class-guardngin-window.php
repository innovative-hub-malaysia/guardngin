<?php
/**
 * The minutes in which an update can break the website: from the moment the old folder goes until the tests are over.
 *
 * All of it happens in one request, which holds a lock as long as it lives. The copy of guard.php in wp-content closes the website
 * for everybody else, and puts the old folder back when this request dies. So there are two ends only: the new version, tested, or
 * the old one. See guard.php for the files.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/guard.php';

/**
 * Class GuardNgin_Window
 */
class GuardNgin_Window {

	/** After so many seconds the guard puts the old version back, also when the request still lives. */
	const LONG = 240;

	/** Seconds that stay for the way back. */
	const REST = 40;

	/** Somebody else is at work. That is no fault of the new version. The last one is said by open() from the join of 1.7.0 on. */
	const BUSY = array( 'another update is not finished', 'another update runs at this moment', 'WordPress itself updates something at this moment', 'GuardNgin does something else at this moment' );

	/** Seconds for the new version to change its data while the website is closed. */
	const STEP = 55;

	/** Seconds that it gets to stop: it does that between two parts of the work. */
	const STOPS = 15;

	/** Option: the last updates, for History, Undo and everybody who wants to know when an update ran. */
	const LOG  = 'guardngin_update_log';
	const LINES = 60;

	/**
	 * 1.5.16.2: seconds for the first page after the files have changed, at least. The server has just unpacked a plugin, and PHP reads all
	 * files of it anew.
	 */
	const FIRST = 30;

	/** 1.5.16.2: so often a page is asked that gives no answer at all, with more seconds between two questions each time. */
	const ASKS = 5;

	/** Bytes that are kept free for the way back. */
	const ROOM = 2 * MB_IN_BYTES;

	/** Key of the test requests of this window. @var string */
	private static $token = '';

	/** Lock of the automatic updates of WordPress, taken by us. @var bool */
	private static $core = false;

	/** Seconds that the copy of the database needed. @var int */
	private static $copied = 0;

	/** The update that is over, but WordPress still shows its maintenance page: state, reason. @var array|null */
	private static $last = null;

	/** Was another request told to change the database? It can still be at work. @var bool */
	private static $asked = false;

	/**
	 * join 1.7.0: the tests needed too long. website = the version before is slow too. unknown = nobody can say whether it was the new
	 * version. unready = its own work was not ready in time, see must(). Empty = it was, or nothing was slow.
	 *
	 * @var string
	 */
	private static $slow = '';

	/**
	 * Say where we are. Only the trials listen: they stop PHP there.
	 *
	 * @param string $name Step.
	 */
	public static function step( $name ) {
		do_action( 'guardngin_update_step', $name );
	}

	/**
	 * Name of the copy of guard.php.
	 *
	 * @return string
	 */
	public static function guard() {
		return WP_CONTENT_DIR . '/fatal-error-handler.php';
	}

	/**
	 * Can the way back work here? Without a request to the website: open() proves it.
	 *
	 * @param string $path   Folder of the plugin or theme.
	 * @param bool   $within Does WordPress make this update? Then its own signs that it is at work do not count.
	 * @return string Reason why not, empty = it can.
	 */
	public static function blocked( $path, $within = false ) {
		$why = self::general();
		if ( '' !== $why ) {
			return $why;
		}
		if ( ! is_dir( $path ) || is_link( $path ) ) {
			return 'its folder is a link, or it has no folder of its own';
		}
		foreach ( array( '.git', '.svn', '.hg' ) as $name ) {
			if ( file_exists( $path . '/' . $name ) ) {
				return 'somebody develops in its folder';
			}
		}
		$dir = self::folder();
		if ( ! $dir ) {
			return 'GuardNgin cannot write into wp-content';
		}
		$own = fileowner( $dir . '/lock' );
		if ( fileowner( $path ) !== $own || ! is_writable( $path ) || ! is_writable( dirname( $path ) ) || ! is_writable( WP_CONTENT_DIR ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return 'its files belong to another user of the server';
		}
		$first = (string) ini_get( 'auto_prepend_file' );
		if ( '' !== $first && ( ! is_readable( $first ) || false !== strpos( (string) file_get_contents( $first ), '/' . basename( $path ) . '/' ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return 'PHP loads it before WordPress, where no way back can be';
		}
		return self::busy( $within );
	}

	/**
	 * What stops every way back on this website.
	 *
	 * @return string Reason, empty = nothing.
	 */
	public static function general() {
		foreach ( array( 'rename', 'flock', 'touch', 'gzopen', 'gzwrite', 'fileowner', 'scandir' ) as $name ) {
			if ( ! GuardNgin_Sight::can( $name ) ) {
				return 'the hosting company switched off a function of PHP that the way back needs (' . $name . ')';
			}
		}
		if ( ( defined( 'WP_DISABLE_FATAL_ERROR_HANDLER' ) && WP_DISABLE_FATAL_ERROR_HANDLER ) || ( is_file( self::guard() ) && ! self::ours() ) ) {
			return 'something else on this website looks after fatal errors already, so the way back has no place';
		}
		return '';
	}

	/**
	 * Is somebody else at work?
	 *
	 * @param bool $within See blocked().
	 * @return string Reason, empty = no.
	 */
	public static function busy( $within = false ) {
		if ( GuardNgin_Guard::read( 'open' ) || GuardNgin_Guard::read( 'back' ) || GuardNgin_Guard::read( 'done' ) || GuardNgin_Guard::read( 'undone' ) ) {
			return 'another update is not finished';
		}
		if ( $within ) {
			return '';
		}
		$page = ABSPATH . '.maintenance';
		if ( is_file( $page ) && filemtime( $page ) > time() - 10 * MINUTE_IN_SECONDS ) {
			return 'another update runs at this moment';
		}
		foreach ( array( 'core_updater', 'auto_updater' ) as $name ) {
			if ( (int) GuardNgin_Lock::fresh( $name . '.lock' ) > time() - ( 'core_updater' === $name ? 15 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS ) ) {
				return 'WordPress itself updates something at this moment';
			}
		}
		return '';
	}

	/**
	 * Is the file for fatal errors our guard?
	 *
	 * @return bool
	 */
	public static function ours() {
		return false !== strpos( (string) @file_get_contents( self::guard(), false, null, 0, 8192 ), 'GuardNgin: the way back while a plugin or theme is updated.' ); // phpcs:ignore WordPress
	}

	/**
	 * The folder for the files of an update. Nobody can look into it from outside.
	 *
	 * @return string Empty = it cannot be made.
	 */
	public static function folder() {
		$dir = GuardNgin_Guard::folder();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		is_file( dirname( $dir ) . '/index.php' ) || @file_put_contents( dirname( $dir ) . '/index.php', "<?php\n// Nothing here.\n" ); // phpcs:ignore WordPress
		foreach ( array( 'index.php' => "<?php\n// Nothing here.\n", '.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n", 'lock' => '', 'door' => '', 'data' => '' ) as $name => $text ) { // On a full disk nobody could make them later.
			if ( ! is_file( $dir . '/' . $name ) && strlen( $text ) !== @file_put_contents( $dir . '/' . $name, $text ) ) { // phpcs:ignore WordPress
				return '';
			}
		}
		return $dir;
	}

	/**
	 * Start. After this the website is closed for everybody else, and nothing of the plugin has changed yet.
	 *
	 * @param array $job    kind, name, title, path, main, from, to, by, active, tables, and pack, sum when there is one.
	 * @param bool  $within Does WordPress' own automatic updater do this? Then it has its lock itself.
	 * @return string Reason why it does not work. Empty = it is open.
	 */
	public static function open( $job, $within = false ) {
		$dir = self::folder();
		if ( ! $dir ) {
			return 'the disk is full, or GuardNgin cannot write into wp-content';
		}
		if ( ! GuardNgin_Guard::hold( 'lock' ) ) {
			return 'another update is not finished';
		}
		// join 1.7.0: such as the button "I think this website was hacked". WordPress does not wait for GuardNgin, see GuardNgin_Way_Home.
		if ( 'wordpress' !== $job['by'] && GuardNgin_Lock::other() ) {
			GuardNgin_Guard::release( 'lock' );
			return 'GuardNgin does something else at this moment';
		}
		GuardNgin_Sight::can( 'set_time_limit' ) && @set_time_limit( self::LONG + 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a hosting company can forbid it.
		ignore_user_abort( true );
		// join 1517: the website rests before it is closed, and not while it is.
		self::page() || GuardNgin_Pace::rest();
		GuardNgin_Pace::closed( true );
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		foreach ( array( 'fresh', 'errors', 'errors.php' ) as $name ) { // "errors": its name before 1.7.5.
			is_file( $dir . '/' . $name ) && unlink( $dir . '/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		self::$slow  = ''; // join 1.7.0.
		$id          = strtolower( wp_generate_password( 32, false ) );
		self::$token = wp_generate_password( 40, false );
		$state       = array(
			'id'    => $id,
			'token' => hash( 'sha256', self::$token ),
			'old'   => $dir . '/' . $id . '/old',
			'bad'   => $dir . '/' . $id . '/bad',
			'time'  => time(),
			'until' => time() + self::LONG,
			'data'  => null,
			'core'  => ! $within,       // The lock of the automatic updates is ours.
			'page'  => self::page(),    // WordPress shows its maintenance page already.
		) + $job;
		if ( $state['page'] ) {
			// WordPress makes this update, and nobody sees the website any more. When PHP is killed before the update is open, the guard
			// reads this and takes the page away.
			@file_put_contents( $dir . '/note', (string) $state['page'] ) && self::put_guard(); // phpcs:ignore WordPress
		}
		self::step( 'arm' );
		// Bytes that no disk can make smaller. The guard deletes them first: then there is room for the way back on a full disk.
		$ok = self::ROOM === @file_put_contents( $dir . '/room', random_bytes( self::ROOM ) ); // phpcs:ignore WordPress
		$ok = $ok && mkdir( $dir . '/' . $id, 0755 ) && copy( $dir . '/index.php', $dir . '/' . $id . '/index.php' ) && self::write( $state ) && self::put_guard(); // phpcs:ignore WordPress.WP.AlternativeFunctions
		self::step( 'armed' );
		// After the state is written: who finds this lock later knows from the state that it is ours.
		self::$core = $ok && ! $within && WP_Upgrader::create_lock( 'auto_updater', 15 * MINUTE_IN_SECONDS );
		self::step( 'locked' );
		$why = $ok ? '' : 'the disk is full, or GuardNgin cannot write into wp-content';
		$why = '' === $why && ! $within && ! self::$core ? 'WordPress itself updates something at this moment' : $why;
		$why = '' === $why ? self::prove( $state ) : $why;
		self::step( 'proved' );
		if ( '' === $why && isset( $job['tables'] ) ) {
			$from         = microtime( true );
			$map          = GuardNgin_Update_Data::copy( $job['tables'] );
			self::$copied = (int) ceil( microtime( true ) - $from );
			self::step( 'copied' );
			$state['data'] = $map;
			$why           = $map && self::write( $state ) ? '' : 'the database could not be copied';
			self::step( 'data' );
		}
		if ( '' !== $why ) {
			// Nothing of the plugin has changed, so there is nothing to write down here.
			GuardNgin_Guard::undo( $id );
			self::data();
			self::settle( $why, false );
			GuardNgin_Pace::closed( false );
		}
		return $why;
	}

	/**
	 * join 1.7.0: WordPress shows its maintenance page, and GuardNgin has to wait some seconds before it opens the update. When PHP is
	 * killed in these seconds, the guard takes the page away. open() writes the same once more.
	 */
	public static function note() {
		$dir  = self::folder();
		$page = self::page();
		$dir && $page && GuardNgin_Guard::hold( 'lock' ) && @file_put_contents( $dir . '/note', (string) $page ) && self::put_guard(); // phpcs:ignore WordPress
	}

	/**
	 * Since when does WordPress show its maintenance page?
	 *
	 * @return int 0 = it does not.
	 */
	private static function page() {
		return preg_match( '~upgrading\s*=\s*(\d+)~', is_file( ABSPATH . '.maintenance' ) ? (string) file_get_contents( ABSPATH . '.maintenance' ) : '', $m ) ? (int) $m[1] : 0; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Write what the guard must know. In one piece, or not at all.
	 *
	 * @param array $state State.
	 * @return bool
	 */
	private static function write( $state ) {
		$file = GuardNgin_Guard::file( 'open' );
		$text = GuardNgin_Guard::HEAD . wp_json_encode( $state );
		return strlen( $text ) === @file_put_contents( $file . '.new', $text ) && file_get_contents( $file . '.new' ) === $text && rename( $file . '.new', $file ) && GuardNgin_Guard::read( 'open' ) === json_decode( wp_json_encode( $state ), true ); // phpcs:ignore WordPress
	}

	/**
	 * Put the guard at its place.
	 *
	 * @return bool
	 */
	public static function put_guard() {
		$text = (string) file_get_contents( __DIR__ . '/guard.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$new  = self::guard() . '.' . wp_generate_password( 8, false );
		$ok   = '' !== $text && strlen( $text ) === @file_put_contents( $new, $text ) && file_get_contents( $new ) === $text && rename( $new, self::guard() ); // phpcs:ignore WordPress
		$ok || @unlink( $new ); // phpcs:ignore WordPress
		return $ok;
	}

	/**
	 * lane deletions-safe: take the guard away. Not while a plugin or theme is being deleted: then it is needed for that.
	 */
	public static function take_guard() {
		if ( self::ours() && ! GuardNgin_Guard::away() ) {
			@unlink( self::guard() ); // phpcs:ignore WordPress
		}
	}

	/**
	 * lane deletions-safe: a deletion is over. The guard goes, when no update needs it.
	 */
	public static function free_guard() {
		foreach ( array( 'open', 'back', 'undone', 'done' ) as $name ) {
			if ( is_file( GuardNgin_Guard::file( $name ) ) ) {
				return;
			}
		}
		is_file( GuardNgin_Guard::folder() . '/note' ) || self::take_guard();
	}

	/**
	 * Does the guard work on this website? It must answer, and it must see that this request lives.
	 *
	 * @param array $state State.
	 * @return string Reason why not.
	 */
	private static function prove( $state ) {
		$r = GuardNgin_Tools::get( add_query_arg( 'guardngin_look', wp_rand( 1000000, 9999999 ), home_url( '/' ) ), array( 'own_time' => true, 'headers' => self::heads( 'prove' ), 'timeout' => 15, 'sslverify' => apply_filters( 'https_local_ssl_verify', false, home_url( '/' ) ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- filter of WordPress.
		$x = json_decode( $r['body'], true );
		return isset( $x['guardngin'] ) && $state['id'] === $x['guardngin'] ? '' : ( $r['code'] ? 'the way back does not answer on this website' : 'the server cannot open its own website' );
	}

	/**
	 * Headers of a test request.
	 *
	 * @param string $step prove, fresh or nothing.
	 * @return array
	 */
	private static function heads( $step = '' ) {
		return array( 'X-GuardNgin-Token' => self::$token, 'X-GuardNgin-Step' => $step );
	}

	/**
	 * The old folder goes out of the way. It is not copied, only its place changes.
	 *
	 * @return bool
	 */
	public static function move() {
		$open = GuardNgin_Guard::read( 'open' );
		self::step( 'move' );
		$ok = $open && @rename( $open['path'], $open['old'] ); // phpcs:ignore WordPress
		self::step( 'moved' );
		return $ok;
	}

	/**
	 * Copy the old folder. For updates that somebody else does: WordPress expects the folder at its place.
	 *
	 * @return bool
	 */
	public static function copy() {
		$open = GuardNgin_Guard::read( 'open' );
		$part = $open ? dirname( $open['old'] ) . '/part' : '';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! $open || ! WP_Filesystem() || ! wp_mkdir_p( $part ) || true !== copy_dir( $open['path'], $part ) ) {
			return false;
		}
		GuardNgin_Pack::rights( $open['path'], $part );
		$sum = GuardNgin_Pack::sum( $open['path'] );
		self::step( 'part' );
		$ok = '' !== $sum && GuardNgin_Pack::sum( $part ) === $sum && rename( $part, $open['old'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		self::step( 'moved' );
		return $ok;
	}

	/**
	 * Open the pages inside the window, before anything has changed. For updates that somebody else does: WordPress shows its
	 * maintenance page already, and only a test request of the window gets past it. The website is closed for all of this, so there are
	 * fewer pages: not the ones where GuardNgin and Form Vault do nothing.
	 *
	 * @param bool $few Only the pages that every website has.
	 * @return array|null before, urls. Null = the home page does not work now.
	 */
	public static function before( $few = false ) {
		$open = GuardNgin_Guard::read( 'open' );
		$open && GuardNgin_Update_Parts::about( $open['path'] );
		$urls   = array_slice( array_diff_key( GuardNgin_Update_Pages::pages( $few ), array( 'phone' => 1, 'posts' => 1 ) ), 0, 8, true );
		$before = array();
		foreach ( $urls as $name => $url ) {
			$r = GuardNgin_Update_Pages::look( $name, $url, self::heads() );
			if ( GuardNgin_Update_Pages::usable( $name, $r ) ) {
				$before[ $name ] = $r;
			} elseif ( 'home' === $name ) {
				return null;
			}
		}
		return array( 'before' => $before, 'urls' => $urls );
	}

	/**
	 * How long may the new version change its data, while the website is closed? The tests and the way back need their time too.
	 *
	 * @param int   $left   Seconds until the way back must begin.
	 * @param float $need   Seconds that all test pages needed before the update.
	 * @param int   $copied Seconds that the copy of the database needed.
	 * @return int 0 = there is no time for it.
	 */
	public static function seconds( $left, $need, $copied ) {
		$n = (int) min( self::STEP, $left - 2 * $need - 10 - 3 * $copied - 5 - 10 - self::STOPS );
		return $n < 10 ? 0 : $n;
	}

	/**
	 * Let the new version change its data. In a request of its own, because this one still has the old version loaded. See
	 * GuardNgin_Update_Steps::inside().
	 *
	 * @param float $need Seconds that all test pages needed before the update.
	 * @return array how: done, none (nothing to change), left (no time for it), later (it takes too long, and the data are as before) or
	 *               error. why.
	 */
	public static function work( $need ) {
		$open    = GuardNgin_Guard::read( 'open' );
		$seconds = $open ? self::seconds( $open['until'] - self::REST - time(), $need, self::$copied ) : 0;
		if ( ! $seconds ) {
			return self::must( $open, array( 'how' => 'left', 'why' => '' ) );
		}
		self::step( 'work' );
		self::$asked = true;
		$url         = GuardNgin_Update_Rocket::is( $open ) ? admin_url( 'admin-ajax.php?action=guardngin_none' ) : home_url( '/' ); // lane 157: WP Rocket does its work only in wp-admin.
		$url         = add_query_arg( 'guardngin_step', $seconds, add_query_arg( 'guardngin_no', wp_rand( 1000000, 9999999 ), $url ) );
		$r           = GuardNgin_Tools::get( $url, array( 'own_time' => true, 'headers' => self::heads( 'fresh' ) + array( 'Cache-Control' => 'no-cache' ), 'timeout' => $seconds + 10, 'sslverify' => apply_filters( 'https_local_ssl_verify', false, home_url( '/' ) ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- filter of WordPress.
		self::step( 'worked' );
		if ( ! self::alone( self::STOPS ) ) {
			return array( 'how' => 'error', 'why' => 'it did not stop after a minute' );
		}
		$at = strpos( $r['body'], '{"guardngin":' );
		$x  = false === $at ? null : json_decode( substr( $r['body'], $at ), true );
		if ( false !== strpos( $r['body'], '<!-- guardngin-fatal -->' ) || isset( $r['headers']['x-guardngin-fatal'] ) ) {
			$x = array( 'how' => 'error', 'why' => 'it ended with a PHP error' . self::error() );
		} elseif ( ! isset( $x['guardngin'], $x['how'], $x['why'] ) || $open['id'] !== $x['guardngin'] || 'later' === $x['how'] ) {
			// Too long, or stopped by the server. Nothing stays half done: the plugin begins from the start when the website is open.
			self::step( 'again' );
			$ok = GuardNgin_Update_Data::restore( $open['data'], true );
			$x  = $ok ? array( 'how' => 'later', 'why' => '' ) : array( 'how' => 'error', 'why' => 'the tables could not be put back' );
			self::step( 'as-before' );
		}
		GuardNgin_Guard::release( 'data' );
		return self::must( $open, $x );
	}

	/**
	 * lane 157: other plugins may change their data later. WP Rocket may not: the next page of a visitor would empty all saved pages at once.
	 * That it was not ready in time is no fault of the new version, so it is tried once more. After that a person decides, see "unready" in
	 * GuardNgin_Update_Plan::decide().
	 *
	 * @param array|null $open The open update.
	 * @param array      $x    See work().
	 * @return array
	 */
	private static function must( $open, $x ) {
		if ( ! $open || ! GuardNgin_Update_Rocket::is( $open ) || ! in_array( $x['how'], array( 'left', 'later' ), true ) ) {
			return $x;
		}
		self::$slow = 'unready';
		return array( 'how' => 'error', 'why' => 'it was not ready in time' );
	}

	/**
	 * Wait until no other request of this update writes into the database. The lock "data" is ours then.
	 *
	 * @param int $seconds How long.
	 * @return bool
	 */
	private static function alone( $seconds ) {
		$end = microtime( true ) + $seconds;
		while ( ! GuardNgin_Guard::hold( 'data' ) ) {
			if ( microtime( true ) >= $end ) {
				return false;
			}
			usleep( 200000 );
		}
		return true;
	}

	/**
	 * Test the website with the new version.
	 *
	 * @param array $before Name => look() before the update.
	 * @param array $urls   Name => address.
	 * @return string What is wrong. Empty = nothing.
	 */
	public static function judge( $before, $urls ) {
		$open       = GuardNgin_Guard::read( 'open' );
		$step       = 'fresh';
		self::$slow = ''; // join 1.7.0.
		if ( ! $open ) {
			return 'the tests needed too long';
		}
		GuardNgin_Update_Parts::about( $open['path'] );
		if ( ! empty( $before['form']['own'] ) && isset( $before['home']['own'] ) ) {
			$before['home']['own'] = 0; // The page that needs the styles decides. Many plugins stop loading them where nobody needs them.
		}
		foreach ( $before as $name => $was ) {
			$bad    = '';
			$silent = false;
			for ( $n = 0; $n < ( $silent ? self::ASKS : 2 ); $n++ ) {
				$left = $open['until'] - self::REST - time();
				if ( $left < 3 ) {
					return 'the tests needed too long';
				}
				$n && GuardNgin_Rules::pause( $n );
				$now    = GuardNgin_Update_Pages::look( $name, $urls[ $name ], self::heads( $step ), min( $left, self::wait( $was, $step ) ), $was );
				$step   = '';
				$bad    = GuardNgin_Update_Pages::worse( $was, $now, empty( $open['undo'] ) );
				$silent = 'gives no answer' === $bad && '' === self::error(); // 1.5.16.2: with a PHP error it is the new version.
				if ( '' === $bad && 'home' === $name && $open['active'] && 'no' === $now['loaded'] ) {
					$bad = 'does not load it any more';
				}
				if ( '' === $bad ) {
					break;
				}
			}
			self::step( 'tested-' . $name );
			if ( '' !== $bad ) {
				$why = trim( GuardNgin_Update_Pages::say( $name ) . ' ' . $bad . self::error() );
				return $silent || 'needs too long' === $bad ? self::compare( $open, $name, $urls[ $name ], $was, $why, $silent ) : $why; // join 1.7.0.
			}
		}
		return $open['active'] && 'plugin' === $open['kind'] && ! self::is_on( $open['name'] ) ? 'the new version switched itself off' : '';
	}

	/**
	 * Seconds that a page may need after the update.
	 *
	 * @param array  $was  The page before it.
	 * @param string $step fresh = the first page after the files have changed.
	 * @return int
	 */
	private static function wait( $was, $step = '' ) {
		return (int) max( 'fresh' === $step ? self::FIRST : 10, 5 + 3 * $was['time'] );
	}

	/**
	 * join 1.7.0: a page needs too long with the new version. Is it the new version, or is the website slow at this moment? The version
	 * before gets the same test now, while the website is still closed for everybody else. After this only back() can follow.
	 *
	 * 1.5.16.2: the same when it gives no answer at all. One time says little about the new version, also when the version before answers.
	 * 1.5.18: the third time it is its fault, see GuardNgin_Update::bad(). Each try closes the website for some minutes.
	 *
	 * @param array  $open   Update.
	 * @param string $name   Page.
	 * @param string $url    Address.
	 * @param array  $was    The page before the update.
	 * @param string $why    What is wrong with the new version.
	 * @param bool   $silent It gave no answer.
	 * @return string Reason for the way back. self::$slow says whether the new version may be tried again.
	 */
	private static function compare( $open, $name, $url, $was, $why, $silent = false ) {
		self::$slow = 'unknown';
		$need       = self::wait( $was, 'fresh' );
		$late       = $why . ', and there was no time to try the version before';
		if ( $open['until'] - self::REST - time() < $need + ( $open['data'] ? 3 * self::$copied + 5 : 0 ) ) {
			return $late;
		}
		self::step( 'before' );
		if ( ! self::as_before( $open ) ) {
			return $why . ', and the version before could not be tried';
		}
		self::step( 'as-it-was' );
		$slow = false;
		for ( $n = 0; $n < 2; $n++ ) {
			if ( $open['until'] - self::REST - time() < $need ) {
				return $late;
			}
			$n && GuardNgin_Rules::pause( 1 );
			$now = GuardNgin_Update_Pages::look( $name, $url, self::heads( $n ? '' : 'fresh' ), $need, $was );
			self::step( 'compared-' . $name );
			if ( '' === GuardNgin_Update_Pages::worse( $was, $now, false ) ) {
				if ( $silent ) {
					self::$slow = 'silent';
					return $why;
				}
				if ( class_exists( 'GuardNgin_Own_Address', false ) && GuardNgin_Own_Address::slows( false ) ) {
					return $why . ', and All-In-One Security makes every own request of this server slower';
				}
				self::$slow = ''; // Quick enough in the same minute, so it is the new version.
				return $why;
			}
			$slow = ! $now['code'] && $now['slow'];
		}
		if ( ! $slow ) {
			return $why . ', and the version before did not work at this moment either';
		}
		self::$slow = 'website';
		return 'the website was slow, not ' . ( empty( $open['undo'] ) ? ( 'step' === $open['kind'] ? 'this step' : 'the new version' ) : 'the version before' );
	}

	/**
	 * join 1.7.0: the folder and the data of before, while the update stays open. The copy of the data stays too: back() does the same
	 * once more, and finds nothing to do.
	 *
	 * @param array $open Update.
	 * @return bool
	 */
	private static function as_before( $open ) {
		if ( ! GuardNgin_Guard::before( $open['id'] ) ) {
			return false;
		}
		self::step( 'old-folder' );
		if ( ! $open['data'] ) {
			return true;
		}
		if ( ! self::alone( self::$asked ? self::STOPS : 0 ) ) {
			return false;
		}
		$ok = GuardNgin_Update_Rocket::back( $open ); // lane 157.
		$ok = GuardNgin_Update_Data::restore( $open['data'], true ) && $ok;
		GuardNgin_Guard::release( 'data' );
		return $ok;
	}

	/**
	 * Is this plugin switched on? From the database, because this request still has the old list.
	 *
	 * @param string $name File of the plugin.
	 * @return bool
	 */
	public static function is_on( $name ) {
		if ( in_array( $name, (array) GuardNgin_Lock::fresh( 'active_plugins', array() ), true ) ) {
			return true;
		}
		return is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $name ] );
	}

	/**
	 * The last error that the guard has seen, for people.
	 *
	 * @return string
	 */
	private static function error() {
		$open = GuardNgin_Guard::read( 'open' );
		foreach ( array_reverse( explode( "\n", (string) @file_get_contents( GuardNgin_Guard::folder() . '/errors.php' ) ) ) as $line ) { // phpcs:ignore WordPress
			$x = json_decode( $line, true );
			// A page of the update before can still have been running.
			if ( $open && isset( $x['text'], $x['file'], $x['id'] ) && $x['id'] === $open['id'] ) {
				return ': ' . $x['text'] . ( false === strpos( $x['text'], $x['file'] ) ? ' (' . $x['file'] . ', line ' . (int) $x['line'] . ')' : '' );
			}
		}
		return '';
	}

	/**
	 * The new version is good.
	 *
	 * @return bool False = it was too late, or the disk is full. Then back() is next.
	 */
	public static function keep() {
		$open = GuardNgin_Guard::read( 'open' );
		self::step( 'keep' );
		$ok = $open && GuardNgin_Guard::keep( $open['id'] );
		self::step( 'kept' );
		$ok && self::settle( '' );
		$ok && GuardNgin_Pace::closed( false ); // join 1517
		return $ok;
	}

	/**
	 * The old version comes back: folder, database, switched on.
	 *
	 * @param string $why  Reason, for History.
	 * @param bool   $line Write a line?
	 * @return bool
	 */
	public static function back( $why, $line = true ) {
		$open = GuardNgin_Guard::read( 'open' );
		self::step( 'back' );
		$ok = ! $open || GuardNgin_Guard::undo( $open['id'] );
		self::step( 'folder' );
		$ok = self::data() && $ok;
		if ( 'cli' === PHP_SAPI && $open ) {
			// The website has its own memory for PHP files. The guard empties it in the next request, and this is one.
			GuardNgin_Update_Pages::look( 'home', home_url( '/' ) );
		}
		self::settle( $why, $line );
		GuardNgin_Pace::closed( false ); // join 1517
		return $ok;
	}

	/**
	 * Second half of the way back. Also the first thing in a request after PHP was killed: the website stays closed until this is done.
	 *
	 * @return bool
	 */
	public static function data() {
		if ( ! GuardNgin_Guard::read( 'back' ) ) {
			return true;
		}
		if ( ! self::alone( self::$asked ? 2 * self::STOPS : 0 ) ) {
			return false; // Who has the lock does it: another request, or the new version itself when it stops.
		}
		$back = GuardNgin_Guard::read( 'back' );
		if ( ! $back ) {
			GuardNgin_Guard::release( 'data' );
			return true; // Somebody did it a moment ago.
		}
		$ok = GuardNgin_Update_Rocket::back( $back ); // lane 157.
		$ok = ( ! $back['data'] || GuardNgin_Update_Data::restore( $back['data'] ) ) && $ok;
		self::step( 'restored' );
		// Also when it did not work: the website opens again, and the copies stay for a person.
		$ok || touch( GuardNgin_Guard::folder() . '/kept' );
		$ok = rename( GuardNgin_Guard::file( 'back' ), GuardNgin_Guard::file( 'undone' ) ) && $ok; // phpcs:ignore WordPress.WP.AlternativeFunctions
		self::step( 'undone' );
		GuardNgin_Guard::release( 'data' );
		return $ok;
	}

	/**
	 * An update is over: write it down and take everything of it away. Can be done again when it was killed.
	 *
	 * @param string|null $why  Reason for the way back. Null = nobody knows, because PHP was stopped.
	 * @param bool        $line Write a line? Not when the update has not begun.
	 */
	public static function settle( $why = null, $line = true ) {
		$done  = GuardNgin_Guard::read( 'done' );
		$state = $done ? $done : GuardNgin_Guard::read( 'undone' );
		$dir   = GuardNgin_Guard::folder();
		if ( GuardNgin_Guard::read( 'open' ) || GuardNgin_Guard::read( 'back' ) ) {
			return;
		}
		if ( ! $state ) {
			self::sweep(); // Killed before anything had begun.
			return;
		}
		if ( ! $done && $state['active'] && 'plugin' === $state['kind'] && empty( $state['network'] ) && ! self::is_on( $state['name'] ) && is_file( $state['main'] ) ) {
			// Only this one goes into the list: somebody can switch another plugin off in this moment.
			GuardNgin_Plugin_List::change(
				static function () use ( $state ) {
					// Without the hooks for switching on: it was on all the time.
					$list   = (array) get_option( 'active_plugins', array() );
					$list[] = $state['name'];
					sort( $list );
					GuardNgin_Watch::turns( $state['name'], true ); // fix undo-watch: no hook says it, and it is our own work.
					update_option( 'active_plugins', $list );
				},
				true
			);
		}
		$line && self::line( $state, (bool) $done, $why );
		self::step( 'written' );
		null === $why ? GuardNgin_Update_Pages::logout_killed() : GuardNgin_Update_Pages::logout();
		$kept = is_file( $dir . '/kept' );
		if ( isset( $state['tables'] ) && ! $kept ) {
			GuardNgin_Update_Data::clean();
		}
		self::step( 'cleaned' );
		if ( $done && null !== $why && ! empty( $state['page'] ) && self::page() === $state['page'] ) {
			// WordPress takes its maintenance page away at the end of this request. Until then the guard stays: when PHP is killed now,
			// the next request takes the page away.
			self::$last = array( $state, $why );
			add_action( 'shutdown', array( __CLASS__, 'finish' ), 1 );
			return;
		}
		self::away( $state, (bool) $done, $why );
	}

	/**
	 * WordPress is ready with our update, or begins with another plugin: take the guard away.
	 */
	public static function finish() {
		if ( self::$last ) {
			list( $state, $why ) = self::$last;
			self::$last          = null;
			self::away( $state, true, $why );
		}
	}

	/**
	 * The last part of settle(): the guard, the folders and the locks go.
	 *
	 * @param array       $state State.
	 * @param bool        $done  The new version stays.
	 * @param string|null $why   Null = the request of the update was killed.
	 */
	private static function away( $state, $done, $why ) {
		self::take_guard();
		GuardNgin_Pack::clear( GuardNgin_Guard::folder() . '/' . $state['id'] );
		self::step( 'cleared' );
		@unlink( GuardNgin_Guard::file( $done ? 'done' : 'undone' ) ); // phpcs:ignore WordPress
		if ( self::$core ) {
			WP_Upgrader::release_lock( 'auto_updater' );
			self::$core = false;
		} elseif ( null === $why ) {
			// Left by the request that was killed. It is ours when it is as old as the update.
			$lock = (int) GuardNgin_Lock::fresh( 'auto_updater.lock' );
			if ( $lock && $lock >= $state['time'] && $lock <= $state['time'] + 5 && $state['core'] ) {
				delete_option( 'auto_updater.lock' );
			}
		}
		self::sweep();
		self::step( 'settled' );
	}

	/** The folder goes too: then no request has to look into it any more. */
	private static function sweep() {
		self::take_guard();
		GuardNgin_Pack::clear( GuardNgin_Guard::folder() );
		GuardNgin_Guard::release( 'lock' );
	}

	/**
	 * One line for the update, and one event for History.
	 *
	 * @param array       $x    Update.
	 * @param bool        $done Is the new version there?
	 * @param string|null $why  Reason, null = PHP was stopped.
	 */
	private static function line( $x, $done, $why ) {
		$log = self::log();
		if ( isset( $log[ $x['id'] ] ) ) {
			return;
		}
		// A database step has no folder that moves: it is open only when it has begun.
		$moved            = $done || 'step' === $x['kind'] || is_dir( dirname( $x['old'] ) . '/bad1' );
		$log[ $x['id'] ]  = array(
			'kind'   => $x['kind'],
			'name'   => $x['name'],
			'title'  => $x['title'],
			'from'   => $x['from'],
			'to'     => $x['to'],
			'start'  => $x['time'],
			'end'    => time(),
			'by'     => $x['by'],
			'user'   => isset( $x['user'] ) ? (int) $x['user'] : 0, // join 1.7.0.
			'result' => $done ? 'updated' : ( $moved ? 'back' : 'failed' ),
			'why'    => null === $why ? 'PHP was stopped in the middle' : $why,
			'killed' => null === $why,
			'pack'   => isset( $x['pack'] ) ? $x['pack'] : '',
			'sum'    => isset( $x['sum'] ) ? $x['sum'] : '',
			'mode'   => isset( $x['mode'] ) ? $x['mode'] : 0,
			'copies' => is_file( GuardNgin_Guard::folder() . '/kept' ),
			'hole'   => ! empty( $x['hole'] ),
			'undo'   => ! empty( $x['undo'] ),
			'shape'  => isset( $x['shape'] ) ? $x['shape'] : '',
			'active' => ! empty( $x['active'] ),
			'data'   => null !== $why && class_exists( 'GuardNgin_Update', false ) ? GuardNgin_Update::$data : '',
			// join 1.7.0: "the tests needed too long" is said where nobody has a page to compare with.
			'slow'   => $done || null === $why ? '' : ( 'the tests needed too long' === $why ? 'unknown' : self::$slow ),
		);
		update_option( self::LOG, array_slice( $log, -self::LINES, null, true ), false );
		if ( class_exists( 'GuardNgin_Update', false ) ) {
			GuardNgin_Update::ended( $x['id'], $log[ $x['id'] ] );
		}
	}

	/**
	 * The last updates.
	 *
	 * @return array Id => line.
	 */
	public static function log() {
		$all = GuardNgin_Lock::fresh( self::LOG, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * After PHP was killed. In every request while the folder of an update is there, so it is short when nothing is wrong.
	 */
	public static function heal() {
		$open = GuardNgin_Guard::read( 'open' );
		if ( $open && ( GuardNgin_Guard::hold( 'lock' ) || time() > $open['until'] ) ) {
			// The guard does this normally. It is not there on the command line, or it was not at its place yet.
			GuardNgin_Guard::undo( $open['id'] );
		} elseif ( $open ) {
			return;
		}
		if ( GuardNgin_Guard::read( 'back' ) && ! self::data() ) {
			return;
		}
		if ( 'cli' === PHP_SAPI && GuardNgin_Guard::read( 'undone' ) && ! is_file( GuardNgin_Guard::folder() . '/fresh' ) && ini_get( 'opcache.enable' ) ) {
			// The next request to the website first makes PHP read the old files again, then it ends this.
			return;
		}
		if ( GuardNgin_Guard::hold( 'lock' ) ) {
			self::settle();
		}
	}
}
