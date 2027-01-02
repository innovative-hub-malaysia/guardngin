<?php
/**
 * Gives pages for visitors 256 MB of memory when the server gives them less.
 *
 * First way: one small file in mu-plugins. WordPress loads it before all normal plugins, so those that fill the memory have more from
 * the start, and it can be tested in the same minute. Second way, only where the first one is not possible: lines of its own in the file
 * .user.ini of the public folder. The server follows that one only after some minutes, so its test comes later.
 *
 * Before: what a page has now, and whether a website may change it here. After: the website is asked in new requests, as a visitor
 * comes. Not more, or a page is worse: everything is taken back. Never wp-config.php, and never more than 256 MB.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-clock.php';
require_once __DIR__ . '/class-guardngin-errors-known.php';

// uninstall.php loads this class without the others.
require_once __DIR__ . '/class-guardngin-sight.php';
require_once __DIR__ . '/class-guardngin-rules.php';
require_once __DIR__ . '/class-guardngin-htaccess.php';
require_once __DIR__ . '/class-guardngin-headers.php';

/**
 * Class GuardNgin_Memory
 */
class GuardNgin_Memory {

	/** The fix. */
	const FIX = 'more-memory';

	/** So much, as the settings of PHP write it. */
	const MUCH = '256M';

	/** Name of the file in mu-plugins. */
	const NAME = 'guardngin-memory.php';

	/**
	 * The file, word for word. The checks know it by exactly this text: when it changes, they must know the one of before too.
	 *
	 * It runs in every request, also when GuardNgin is gone: no option, no other file, and nothing that can fail. Newer versions of PHP have a
	 * highest value (max_memory_limit) and give a warning when 256 MB are more than that, so the line is silent.
	 */
	const TEXT = <<<'PHP'
<?php
/**
 * GuardNgin: a page gets 256 MB of memory when the server gives it less. This file does nothing else. It may be deleted.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

( static function () {
	if ( ! function_exists( 'ini_get' ) || ! function_exists( 'ini_set' ) ) {
		return;
	}
	$has  = trim( (string) ini_get( 'memory_limit' ) );
	$unit = strtolower( substr( $has, -1 ) );
	$has  = (float) $has * ( 'g' === $unit ? 1073741824 : ( 'm' === $unit ? 1048576 : ( 'k' === $unit ? 1024 : 1 ) ) );
	if ( $has > 0 && $has < 268435456 ) {
		@ini_set( 'memory_limit', '256M' );
	}
} )();

PHP;

	/** The lines in .user.ini. */
	const LINES = "; BEGIN GuardNgin memory\nmemory_limit = 256M\n; END GuardNgin memory\n";

	/** Option: that file as it was before, and where it is. */
	const COPY = 'guardngin_memory_copy';

	/** Transient: so many tries in the last hour got no clear answer from the website, or PHP stopped in them. */
	const TRIES = 'guardngin_memory_tries';

	/** So many of them, 10 minutes apart. After that it is tried again only after some hours. */
	const MOST = 3;

	/**
	 * A website with too little memory breaks off in some requests and not in others. So a page is asked so often at most, before the change and
	 * after it, until it gives a good answer.
	 */
	const ASKS = 4;

	/** Seconds for all questions of one request together. */
	const LIMIT = 60;

	/** One question can take so long. When less is left, the test goes on in a new request, but not in more than ROUNDS. */
	const ROOM   = 12;
	const ROUNDS = 8;

	/** A .user.ini is small. */
	const SIZE = 20000;

	/**
	 * Only for tests: so much has a request of the website. The command line does not know it.
	 *
	 * @var string|null
	 */
	public static $here = null;

	// ---------------------------------------------------------------- What is there.

	/**
	 * The file of the first way.
	 *
	 * @return string
	 */
	public static function file() {
		return WPMU_PLUGIN_DIR . '/' . self::NAME;
	}

	/**
	 * Is this the file of GuardNgin, at its place and word for word?
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function is_ours( $path ) {
		return self::NAME === basename( $path ) && wp_normalize_path( $path ) === wp_normalize_path( self::file() ) && self::TEXT === GuardNgin_Htaccess::read( $path );
	}

	/**
	 * Has GuardNgin raised the memory of this website, and is its change still there?
	 *
	 * @return bool
	 */
	public static function is_in() {
		return self::is_ours( self::file() ) || false !== strpos( (string) GuardNgin_Htaccess::read( self::settings() ), self::LINES );
	}

	/**
	 * The file with the settings of PHP in the public folder.
	 *
	 * @param string $name Its name on this server. Empty = the one that GuardNgin has changed.
	 * @return string
	 */
	private static function settings( $name = '' ) {
		$copy = '' === $name ? get_option( self::COPY ) : null;
		return is_array( $copy ) ? $copy['file'] : dirname( GuardNgin_Headers::file() ) . '/' . ( '' === $name ? '.user.ini' : $name );
	}

	/**
	 * What can GuardNgin do here? For the point about the memory.
	 *
	 * @param bool $locked Has the hosting company locked the value?
	 * @return string in = it did it already, main = the main website of the network does it for all, locked = nothing, off = it does not do it by
	 *                itself now, because it did not work or a person took it back, fix = it does it, or is in the middle of it.
	 */
	public static function help( $locked ) {
		if ( GuardNgin_Fixes::is_open( self::FIX ) ) {
			return 'fix';
		}
		if ( GuardNgin_Sight::aside( array( __CLASS__, 'is_in' ) ) ) {
			return 'in';
		}
		if ( is_multisite() && ! is_main_site() ) {
			return 'main';
		}
		return $locked ? 'locked' : ( GuardNgin_Fix_Log::off( self::FIX ) ? 'off' : 'fix' );
	}

	/**
	 * Has the hosting company locked the value? Only for the PHP of the website.
	 *
	 * @return bool
	 */
	public static function is_locked() {
		return ! ( GuardNgin_Sight::aside( array( __CLASS__, 'access' ) ) & ( INI_USER | INI_PERDIR ) );
	}

	/**
	 * What PHP says about the value in this request. Only for the PHP of the website.
	 *
	 * @return array locked = a website cannot change it at all, can = a file of WordPress can, ini = name of the settings file in a folder, and
	 *               after how many seconds PHP reads it again. An empty list = this PHP does not read one.
	 */
	public static function here() {
		return GuardNgin_Sight::aside(
			static function () {
				$may  = self::access();
				$name = basename( (string) GuardNgin_Sight::ask( 'ini_get', 'user_ini.filename' ) );
				return array(
					'locked' => self::is_locked(),
					'can'    => $may & INI_USER && self::may(),
					'ini'    => $may & INI_PERDIR && '' !== $name && in_array( PHP_SAPI, array( 'cgi-fcgi', 'fpm-fcgi', 'litespeed' ), true ) ? array( $name, max( 0, (int) GuardNgin_Sight::ask( 'ini_get', 'user_ini.cache_ttl' ) ) ) : array(),
				);
			}
		);
	}

	/**
	 * Who may change the value? When the server sets it with "admin" in the name of the setting, only the server itself.
	 *
	 * @return int INI_USER, INI_PERDIR and INI_SYSTEM together. When nobody can ask for it, all of them: the test shows it.
	 */
	public static function access() {
		$all = GuardNgin_Sight::ask( 'ini_get_all' );
		return isset( $all['memory_limit']['access'] ) ? (int) $all['memory_limit']['access'] : INI_ALL;
	}

	/**
	 * May a file of WordPress change the value? Tried in this request, and put back.
	 *
	 * @return bool
	 */
	private static function may() {
		$t  = 'GuardNgin_Tools';
		$is = GuardNgin_Sight::ask( 'ini_get', 'memory_limit' );
		if ( ! is_string( $is ) || ! GuardNgin_Sight::can( 'ini_set' ) ) {
			return false;
		}
		if ( defined( 'GUARDNGIN_MEMORY' ) && $t::bytes( GUARDNGIN_MEMORY ) < $t::bytes( $is ) ) {
			return true; // WordPress has done it in this request already, for the timer.
		}
		GuardNgin_Sight::ask( 'ini_set', 'memory_limit', self::MUCH );
		$now = (string) GuardNgin_Sight::ask( 'ini_get', 'memory_limit' );
		GuardNgin_Sight::ask( 'ini_set', 'memory_limit', $is );
		return $t::bytes( $now ) > $t::bytes( $is );
	}

	/**
	 * So much did this request have at its start, as every page.
	 *
	 * @return string|null Null = nobody knows it, or this is the command line.
	 */
	private static function mine() {
		return 'cli' !== PHP_SAPI && defined( 'GUARDNGIN_MEMORY' ) ? GUARDNGIN_MEMORY : self::$here;
	}

	/**
	 * How much does a page for visitors have, and what may a website change? The command line has a PHP of its own, so there the website
	 * says it. When it does not answer, because its memory is full in that request too, the newest line of its log says it.
	 *
	 * @return array As here(), and has = the value. Null = nobody knows.
	 */
	private static function now() {
		if ( 'cli' !== PHP_SAPI || null !== self::$here ) {
			return array( 'has' => self::mine() ) + self::here();
		}
		for ( $n = 0, $v = array(); $n < self::ASKS && ! $v; $n++ ) {
			$n && GuardNgin_Rules::pause( 1 );
			$v = self::ask();
		}
		$has = isset( $v['memory_limit'] ) ? (string) $v['memory_limit'] : null;
		if ( ! $v ) {
			$full = GuardNgin_Errors_Known::full( GuardNgin_Tools::bytes( self::MUCH ) );
			$has  = $full['n'] && $full['last'] > time() - DAY_IN_SECONDS ? (string) $full['size'] : null;
		}
		return array( 'has' => $has ) + ( isset( $v['memory']['ini'] ) ? $v['memory'] : array( 'locked' => false, 'can' => true, 'ini' => array() ) );
	}

	/**
	 * Ask the website in a new request.
	 *
	 * @return array See GuardNgin_Check_Php::values(). An empty list = no answer.
	 */
	private static function ask() {
		GuardNgin_Runner::load( 'php' ); // Only a round has loaded it already.
		return GuardNgin_Check_Php::ask( self::ROOM );
	}

	/**
	 * Is this less than a website needs?
	 *
	 * @param string|null $has Value.
	 * @return bool|null Null = nobody knows the value.
	 */
	private static function is_low( $has ) {
		$is = GuardNgin_Tools::bytes( (string) $has );
		return $is > 0 ? $is < GuardNgin_Tools::bytes( self::MUCH ) : null;
	}

	/**
	 * A value in words.
	 *
	 * @param string $has Value.
	 * @return string
	 */
	private static function mb( $has ) {
		$is = GuardNgin_Tools::bytes( $has );
		return PHP_INT_MAX === $is ? 'no limit' : max( 1, (int) round( $is / MB_IN_BYTES ) ) . ' MB';
	}

	// ---------------------------------------------------------------- When.

	/**
	 * The point has seen that it is too low: GuardNgin does it now, in a request of its own, also when PHP stopped in a try and the next one is
	 * planned for later.
	 */
	public static function plan() {
		$next = wp_next_scheduled( GuardNgin_Schedule::MEMORY );
		if ( ! GuardNgin_Site::readonly() && ! GuardNgin_Fixes::is_open( self::FIX ) && ( ! $next || $next > time() ) ) {
			GuardNgin_Clock::at( GuardNgin_Schedule::MEMORY, time() );
		}
	}

	/**
	 * May this website do it by itself, and is it not done yet?
	 *
	 * @return bool
	 */
	private static function is_free() {
		return ! GuardNgin_Site::readonly() && ! ( is_multisite() && ! is_main_site() ) && ! self::is_in();
	}

	/**
	 * Every part of a round begins with this, as long as a request of the website has too little. What comes after it can break off, and after
	 * each break the round rests. The command line does not know it before the check of PHP, and then the timer comes. The caller has the lock.
	 *
	 * @return bool Did this request try it? Then the round goes on in the next one, and that one has more when it worked.
	 */
	public static function before_round() {
		$off = GuardNgin_Fix_Log::off( self::FIX );
		if ( ! self::is_low( self::mine() ) || self::is_locked() || ! self::is_free() || GuardNgin_Fixes::is_open( self::FIX ) ) {
			return false;
		}
		// The timer tries it again later. Only when PHP stopped in it, the next part does.
		if ( $off && 'PHP stopped during this fix.' !== $off['message'] ) {
			return false;
		}
		if ( GuardNgin_Job::left() < self::ROOM || GuardNgin_Steps::going() || (int) get_transient( self::TRIES ) >= self::MOST ) {
			return false;
		}
		return self::work();
	}

	/**
	 * The timer. When nothing is to do, History gets no line.
	 */
	public static function timer() {
		if ( ! self::is_free() ) {
			return;
		}
		$off = GuardNgin_Fix_Log::off( self::FIX );
		if ( $off && ( ! $off['until'] || ! get_transient( self::TRIES ) ) ) {
			return;
		}
		// Other timers can have used this request up. And a change of something else that is being tested comes first.
		$lock = GuardNgin_Job::left() < self::ROOM || GuardNgin_Steps::going() ? '' : GuardNgin_Lock::take();
		if ( ! $lock ) {
			GuardNgin_Clock::at( GuardNgin_Schedule::MEMORY, time() + 2 * MINUTE_IN_SECONDS );
			return;
		}
		try {
			self::work();
		} finally {
			GuardNgin_Lock::give( $lock );
		}
	}

	/**
	 * One try. Counted and planned before the work: this request can be one of those in which PHP stops.
	 *
	 * @return bool False = nothing was tried, for example because the hosting company has locked the value.
	 */
	private static function work() {
		$tries = 1 + (int) get_transient( self::TRIES );
		$more  = $tries < self::MOST;
		set_transient( self::TRIES, $tries, HOUR_IN_SECONDS );
		GuardNgin_Clock::at( GuardNgin_Schedule::MEMORY, $more ? time() + 10 * MINUTE_IN_SECONDS : 0 );
		$is = self::now();
		$r  = $is['locked'] || false === self::is_low( $is['has'] ) ? array() : GuardNgin_Fixes::apply( self::FIX, 'automatic' );
		$over = empty( $r['unsure'] ) || ! empty( $r['seldom'] );
		if ( $over ) {
			GuardNgin_Clock::at( GuardNgin_Schedule::MEMORY, 0 );
		}
		if ( $over || ! $more ) {
			delete_transient( self::TRIES );
		}
		return ! empty( $r['ok'] ) || ( $r && GuardNgin_Fix_Log::off( self::FIX ) );
	}

	// ---------------------------------------------------------------- The change.

	/**
	 * Raise it.
	 *
	 * @return array ok, message, old, new, later. waits = it is changed, and can be tested so many seconds later.
	 */
	public static function raise() {
		if ( is_multisite() && ! is_main_site() ) {
			return array( 'ok' => false, 'message' => 'The main website of this network does this for all websites in it. Press the button there.' );
		}
		if ( self::is_in() ) {
			return array( 'ok' => false, 'message' => 'GuardNgin has raised it already, and the server does not give a page more.', 'later' => true );
		}
		return self::timed(
			static function () {
				$is  = self::now();
				$low = self::is_low( $is['has'] );
				if ( null === $low ) {
					return array( 'ok' => false, 'message' => 'The website did not say how much memory a page has, so nothing was changed.', 'later' => 'night', 'unsure' => true );
				}
				if ( ! $low ) {
					self::tell( $is['has'] );
					return array( 'ok' => true, 'message' => 'A page for visitors has ' . self::mb( $is['has'] ) . ' of memory now. That is enough, so GuardNgin changed nothing.' );
				}
				$old = array( 'was' => (string) $is['has'] );
				if ( $is['locked'] ) {
					return self::failed( 'The hosting company has locked this value, so no website can change it itself.', $old, false );
				}
				$no = $is['can'] ? self::blocked() : 'PHP does not let a website change this value here.';
				if ( '' !== $no && ( ! $is['ini'] || null === self::added( GuardNgin_Htaccess::read( self::settings( $is['ini'][0] ) ) ) ) ) {
					return self::failed( $no, $old, false );
				}
				$new = array( 'way' => '' === $no ? 'file' : 'ini' ) + $old + self::pages() + array( 'time' => time(), 'ini' => $is['ini'] );
				if ( ! GuardNgin_Fixes::note( array(), $new ) ) {
					return self::failed( 'GuardNgin could not write down what it does.', $old, true );
				}
				return '' === $no ? self::first( $new, true ) : self::second( $new );
			}
		);
	}

	/**
	 * The change is there, or PHP was killed right before it. Test it, and keep it or take it back.
	 *
	 * @param array $old  Not used.
	 * @param array $new  way, was, pages, shaky, time, ini: see raise(). has and round: see tested().
	 * @param bool  $back The test stops every time: only take it back.
	 * @return array As raise().
	 */
	public static function finish( $old, $new, $back ) {
		if ( $back ) {
			return self::failed( 'The test stopped every time.', $new, true );
		}
		return self::timed(
			static function () use ( $new ) {
				return 'file' === $new['way'] ? self::first( $new, false ) : self::tested( $new, false );
			}
		);
	}

	/**
	 * All questions of this request together have a limit, because the server must not stop PHP in between.
	 *
	 * @param callable $do Work.
	 * @return array
	 */
	public static function timed( $do ) { // lane values: public
		return GuardNgin_Htaccess::timed( $do, max( 1, min( self::LIMIT, GuardNgin_Job::left() - 1 ) ) );
	}

	/**
	 * Why can the file of the first way not be written?
	 *
	 * @return string Empty = it can.
	 */
	private static function blocked() {
		if ( null !== GuardNgin_Htaccess::read( self::file() ) ) {
			return 'In the folder mu-plugins is a file with the name ' . self::NAME . ', and it is not the one of GuardNgin.';
		}
		return wp_is_writable( is_dir( WPMU_PLUGIN_DIR ) ? WPMU_PLUGIN_DIR : dirname( WPMU_PLUGIN_DIR ) ) ? '' : 'WordPress may not write into the folder mu-plugins.';
	}

	/**
	 * First way: write the file, when it is not there yet, and test it.
	 *
	 * @param array $new  See raise().
	 * @param bool  $busy Has this request asked the website something already?
	 * @return array
	 */
	private static function first( $new, $busy ) {
		if ( ! self::is_ours( self::file() ) && ! ( wp_mkdir_p( WPMU_PLUGIN_DIR ) && GuardNgin_Htaccess::put( self::file(), self::TEXT, null ) ) ) {
			return self::failed( 'WordPress could not write its file into the folder mu-plugins.', $new, true );
		}
		return self::tested( $new, $busy );
	}

	/**
	 * Second way: the lines in .user.ini. A copy of the file comes first.
	 *
	 * @param array $new See raise().
	 * @return array
	 */
	private static function second( $new ) {
		$file = self::settings( $new['ini'][0] );
		$text = GuardNgin_Htaccess::read( $file );
		$copy = array( 'file' => $file, 'text' => $text );
		$add  = self::added( $text );
		update_option( self::COPY, $copy, false );
		if ( null === $add || GuardNgin_Lock::fresh( self::COPY ) !== $copy || ! GuardNgin_Htaccess::put( $file, $add, $text ) ) {
			return self::failed( 'WordPress could not change the file ' . $new['ini'][0] . '.', $new, true );
		}
		return self::tested( $new, true );
	}

	/**
	 * The settings file with the lines of GuardNgin at its end: there the last value counts, and the part of another plugin stays as it is.
	 *
	 * @param string|null|false $text Its text, null = there is none, false = nobody can read it.
	 * @return string|null Null = it is not safe to add something.
	 */
	private static function added( $text ) {
		// After a line such as [PATH=...] the rest counts only for that folder.
		if ( false === $text || strlen( (string) $text ) > self::SIZE || preg_match( '~^\s*\[\s*(?:PATH|HOST)\s*=~mi', (string) $text ) ) {
			return null;
		}
		$text = (string) $text . ( '' === (string) $text || "\n" === substr( $text, -1 ) ? '' : "\n" ) . self::LINES;
		// PHP stops reading at a mistake, and then it does not come to these lines.
		$is = GuardNgin_Sight::ask( 'parse_ini_string', $text, false, INI_SCANNER_NORMAL );
		return isset( $is['memory_limit'] ) && self::MUCH === $is['memory_limit'] ? $text : null;
	}

	// ---------------------------------------------------------------- The test.

	/**
	 * The home page, another page and the login, as they are before. A page that never gives a good answer cannot get worse, so it does not
	 * count. One that breaks off only sometimes counts, and then an error after the change proves nothing.
	 *
	 * @return array pages = address => code, and is the page complete? shaky = do pages of this website break off without the change too?
	 */
	public static function pages() { // lane values: public
		$out   = array();
		$shaky = 0 < GuardNgin_Errors_Known::full( GuardNgin_Tools::bytes( self::MUCH ) )['n'];
		$first = true;
		foreach ( array_unique( array_merge( array_slice( array_values( GuardNgin_Tools::sample_pages() ), 0, 2 ), array( wp_login_url() ) ) ) as $url ) {
			for ( $n = 0; $n < self::ASKS && ( $first || GuardNgin_Htaccess::left() >= self::ROOM ); $n++ ) {
				$first = false;
				$is    = self::page( $url );
				$error = ! $is[0] || $is[0] >= 500;
				$shaky = $shaky || $error;
				if ( ! $error ) {
					$out[ $url ] = $is;
				}
				if ( ! $error && ( $is[1] || 200 !== $is[0] ) ) {
					break;
				}
			}
		}
		return array( 'pages' => $out, 'shaky' => $shaky );
	}

	/**
	 * A page as a visitor gets it.
	 *
	 * @param string $url Address.
	 * @return array Code, and is it complete? PHP can stop in the middle of a page that has begun with 200.
	 */
	public static function page( $url ) { // lane values: public
		$r = GuardNgin_Htaccess::page(
			$url,
			static function ( $r ) {
				return false !== stripos( $r['body'], '</html>' );
			},
			1
		);
		return array( $r['code'], (bool) $r['say'] );
	}

	/**
	 * Test the change in new requests, and keep it or take it back. On a slow website that needs more than one request of its own.
	 *
	 * @param array $new  See raise(). has = what a page has with the change. pages = those that are not tested yet. round = requests until now.
	 * @param bool  $busy Has this request asked the website something already? If not, its first question always comes.
	 * @return array
	 */
	private static function tested( $new, $busy ) {
		if ( ! self::is_in() ) {
			return self::failed( 'The change was gone before its test.', $new, 'night' );
		}
		// Every process of PHP must have read the settings file again.
		$wait = 'ini' === $new['way'] ? $new['time'] + $new['ini'][1] + MINUTE_IN_SECONDS - time() : 0;
		if ( $wait > 0 ) {
			return array( 'ok' => true, 'waits' => $wait, 'message' => 'The memory is raised. The server follows after some minutes, and GuardNgin tests it then.' );
		}
		$t     = 'GuardNgin_Tools';
		$round = isset( $new['round'] ) ? $new['round'] : 0;
		$may   = static function () use ( &$busy ) {
			$is   = ! $busy || GuardNgin_Htaccess::left() >= self::ROOM;
			$busy = true;
			return $is;
		};
		for ( $n = 0; $n < self::ASKS && ! isset( $new['has'] ); $n++ ) {
			if ( ! $may() ) {
				return self::later( $new, $round );
			}
			$n && GuardNgin_Rules::pause( 1 );
			$v   = self::ask();
			$has = isset( $v['memory_limit'] ) ? (string) $v['memory_limit'] : ( isset( $has ) ? $has : null );
			if ( $t::bytes( (string) $has ) > $t::bytes( $new['was'] ) ) {
				$new['has'] = $has;
			}
		}
		if ( ! isset( $new['has'] ) ) {
			return null === $has ? self::failed( 'The website did not say how much memory a page has with it.', $new, 'night' ) : self::failed( 'A page for visitors still has ' . self::mb( $has ) . ' with it.', $new, true );
		}
		foreach ( $new['pages'] as $url => $was ) {
			for ( $n = 0, $good = false; $n < self::ASKS && ! $good; $n++ ) {
				if ( ! $may() ) {
					return self::later( $new, $round );
				}
				$n && GuardNgin_Rules::pause( 1 );
				$is   = self::page( $url );
				$good = $is[0] === $was[0] && ( $is[1] || ! $was[1] );
			}
			if ( ! $good ) {
				$bad = ! $new['shaky'] && ( $is[0] >= 500 || $is[0] === $was[0] );
				return self::failed( $bad ? 'This page had an error with it: ' . $url . '.' : 'The website gave no clear answer.', $new, $bad ? false : 'night' );
			}
			unset( $new['pages'][ $url ] );
		}
		self::tell( $new['has'] );
		GuardNgin_Schedule::rested();
		GuardNgin_Fixes::more_room();
		$has = self::mb( $new['has'] );
		return array(
			'ok'      => true,
			'message' => 'Pages for visitors have ' . ( 'no limit' === $has ? 'no limit for their memory' : $has . ' of memory' ) . ' now. Before it was ' . self::mb( $new['was'] ) . '.' . ( self::is_low( $new['has'] ) ? ' The server does not give them more.' : '' ),
			'old'     => array(),
			'new'     => array( 'way' => $new['way'], 'was' => $new['was'] ),
			'quiet'   => true,
		);
	}

	/**
	 * The time of this request is up: the test goes on in the next one.
	 *
	 * @param array $new   See tested().
	 * @param int   $round Requests before this one.
	 * @return array
	 */
	private static function later( $new, $round ) {
		if ( $round >= self::ROUNDS ) {
			return self::failed( 'The website was too slow for the test.', $new, true );
		}
		return array( 'ok' => true, 'waits' => 1, 'message' => 'The memory is raised. The website is slow, so GuardNgin goes on with the test in a new request.', 'new' => array( 'round' => $round + 1 ) + $new );
	}

	/**
	 * Did a try of an earlier night end with the same answer? Then the website will hardly say something else in the next one.
	 *
	 * @param string $why One sentence.
	 * @return bool
	 */
	private static function was_so( $why ) {
		$is = false;
		foreach ( GuardNgin_Fix_Log::log() as $l ) {
			if ( self::FIX === $l['fix'] && 'automatic' === $l['by'] && $l['time'] > time() - 2 * WEEK_IN_SECONDS ) {
				$is = ! $l['ok'] && ( $is || ( $l['time'] < time() - 12 * HOUR_IN_SECONDS && false !== strpos( $l['message'], $why ) ) );
			}
		}
		return $is;
	}

	/**
	 * It did not work: take the change back.
	 *
	 * @param string      $why   One sentence.
	 * @param array       $new   See raise().
	 * @param bool|string $later Is it tried again? See GuardNgin_Fixes::until(). night = the website gave no clear answer.
	 *                           The same answer in a second night: from then on once a week, because each try writes a file and takes it away.
	 * @return array
	 */
	private static function failed( $why, $new, $later ) {
		$seldom = 'night' === $later && self::was_so( $why );
		$left   = self::out();
		self::tell( $new['was'] );
		return array( 'ok' => false, 'message' => $why . ( $left ? ' WordPress could not take the change back: ' . implode( ', ', $left ) . '.' : ' Everything is as before.' ) ) + ( $later ? array( 'later' => $seldom ? 7 : $later ) : array() ) + ( 'night' === $later ? array( 'unsure' => true ) : array() ) + ( $seldom ? array( 'seldom' => true ) : array() );
	}

	/**
	 * So much has a page for visitors now. This request itself still has what it got at its start.
	 *
	 * @param string $has Value.
	 */
	public static function tell( $has ) {
		GuardNgin_Runner::load( 'php' );
		GuardNgin_Check_Php::$told = (string) $has;
	}

	/**
	 * The point says at once how it is now. Called when the line in the log is written, because the point looks at it.
	 */
	public static function look() {
		GuardNgin_Runner::load( 'php' );
		foreach ( GuardNgin_Check_Php::memory() as $item ) {
			GuardNgin_Results::replace( 'php', $item, true );
		}
	}

	// ---------------------------------------------------------------- The way back.

	/**
	 * Undo.
	 *
	 * @return array ok, message.
	 */
	public static function undo() {
		$left = self::out();
		return $left ? array( 'ok' => false, 'message' => 'WordPress could not change this: ' . implode( ', ', $left ) . '.' ) : array( 'ok' => true, 'message' => 'GuardNgin took its change back. A page has again as much memory as the server gives it.' );
	}

	/**
	 * Take the file and the lines away, whichever is there, and only when they are word for word the own ones.
	 *
	 * @return array Files where that was not possible.
	 */
	public static function out() {
		$left = array();
		if ( self::is_ours( self::file() ) && ! GuardNgin_Htaccess::put( self::file(), null, self::TEXT ) ) {
			$left[] = self::file();
		}
		$file = self::settings();
		$text = GuardNgin_Htaccess::read( $file );
		if ( is_string( $text ) && false !== strpos( $text, self::LINES ) ) {
			$copy = get_option( self::COPY );
			$rest = str_replace( self::LINES, '', $text );
			// When nobody else has changed it since, it gets exactly its old text. A file that GuardNgin has made goes.
			$was = is_array( $copy ) && self::added( $copy['text'] ) === $text ? $copy['text'] : ( '' === $rest ? null : $rest );
			if ( ! GuardNgin_Htaccess::put( $file, $was, $text ) ) {
				$left[] = $file;
			}
		}
		$left || delete_option( self::COPY );
		return $left;
	}
}
