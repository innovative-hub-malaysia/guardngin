<?php
/**
 * The firewall of All-In-One Security before every page. Without this it starts together with WordPress, so a PHP file that is called
 * directly has no protection.
 *
 * PHP loads the file aios-bootstrap.php first when a line in .htaccess or .user.ini says so. That line can stop every page before
 * WordPress starts, and PHP reads .user.ini only every 5 minutes, so a mistake would stay for as long. So everything is tried in a folder
 * of its own first, where PHP reads it at once. And the way back does not wait for PHP: aios-bootstrap.php stays, without a firewall in it.
 *
 * The plugin has a button for this. It empties files before it writes them, and it also changes wp-config.php; both are not done here.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-standard-aios.php';

/**
 * Class GuardNgin_Standard_Firewall
 */
class GuardNgin_Standard_Firewall extends GuardNgin_Standard_Profile {

	/** The lines of the plugin in .htaccess and .user.ini. An empty line above goes too, but never the end of the line above. */
	const BLOCK = '~(?:(?<=\n)\r?\n)?# Begin AIOWPSEC Firewall.*?# End AIOWPSEC Firewall(?:\r?\n)?~is';

	/** PHP files that WordPress and firewalls have in the public folder. */
	const KNOWN = array( 'index.php', 'xmlrpc.php', 'wp-activate.php', 'wp-blog-header.php', 'wp-comments-post.php', 'wp-config.php', 'wp-config-sample.php', 'wp-cron.php', 'wp-links-opml.php', 'wp-load.php', 'wp-login.php', 'wp-mail.php', 'wp-settings.php', 'wp-signup.php', 'wp-trackback.php', 'aios-bootstrap.php', 'wordfence-waf.php' );

	/** What stays in aios-bootstrap.php when the firewall is taken back. Without the file every page would stop until PHP reads .user.ini again. */
	const NONE = "<?php\n// The firewall of All-In-One Security does not run here. Do not delete this file: PHP can still ask for it.\n";

	/** Seconds for a trial. A server can read a new .htaccess late. */
	const TRIAL = 12;

	/** What the website says about its PHP: sapi, name (of the file that it reads), every (seconds). @var array */
	private static $php = array();

	/** Seconds until the change of this request counts. @var int */
	private static $late = 0;

	/** @return string */
	public static function name() {
		return 'the early firewall';
	}

	/** @return string */
	public static function title() {
		return 'Set up the firewall of All-In-One Security';
	}

	/** @return array */
	public static function point() {
		return array( 'The firewall of All-In-One Security does not run before every page', 'It starts together with WordPress, so a PHP file that is called directly has no protection. GuardNgin lets it run first: with the file aios-bootstrap.php and a line in .htaccess or .user.ini. It tries both in a folder of their own, tests the website, and goes back when something is not as before. On some servers this takes 5 minutes.' );
	}

	/** @return string */
	public static function part() {
		return 'security:firewall';
	}

	/** @return string */
	public static function ready() {
		$why = GuardNgin_Standard_Aios::ready();
		if ( $why || is_multisite() ) {
			return $why ? $why : 'In a network of websites a person sets this firewall up.';
		}
		foreach ( array( 'Bootstrap', 'Muplugin', 'Userini', 'Htaccess', 'Litespeed' ) as $name ) {
			if ( ! class_exists( 'AIOWPSecurity_Block_' . $name ) ) {
				return 'This version of All-In-One Security works in another way.';
			}
		}
		return '';
	}

	/**
	 * Nobody has set the plugin up: then this is a part of it.
	 *
	 * @return bool
	 */
	public static function fresh() {
		return GuardNgin_Standard::state( 'aios' )['agreed'] > 0;
	}

	/**
	 * Path of the file that runs first.
	 *
	 * @return string
	 */
	private static function boot() {
		return AIOWPSecurity_Utility_Firewall::get_bootstrap_path();
	}

	/**
	 * Is that file there, with a firewall in it?
	 *
	 * @return bool False also when it only holds the place.
	 */
	public static function there() {
		return GuardNgin_Sight::is_file( self::boot() ) && ! self::holds( GuardNgin_Sight::text( self::boot() ) );
	}

	/**
	 * Lane fire-back: what holds the place. While the security plugin is changed, it loads the old firewall: PHP asks for this file for some
	 * more minutes, and a page out of a page cache has no other firewall.
	 *
	 * @param string $old The old firewall. Empty = none.
	 * @return string
	 */
	private static function place( $old ) {
		return self::NONE . ( '' === $old ? '' : "if (file_exists('$old')) {\n\tinclude_once('$old');\n}\n" );
	}

	/**
	 * Lane fire-back: does this text only hold the place? Word for word.
	 *
	 * @param mixed $text Text of aios-bootstrap.php.
	 * @return bool
	 */
	public static function holds( $text ) {
		if ( ! is_string( $text ) || 0 !== strpos( $text, self::NONE ) ) {
			return false;
		}
		return self::NONE === $text || ( preg_match( "~include_once\('([^'\r\n]+)'\);\n\}\n\z~", $text, $m ) && GuardNgin_Security_Swap::is_early( $m[1] ) && self::place( $m[1] ) === $text );
	}

	/**
	 * Files that run before every page now.
	 *
	 * @return array Paths.
	 */
	private static function first() {
		GuardNgin_Runner::load( 'security' );
		$is = 'cli' === PHP_SAPI ? '' : (string) GuardNgin_Sight::ask( 'ini_get', 'auto_prepend_file' );
		return array_unique( array_merge( array_keys( GuardNgin_Check_Security::prepends() ), '' === $is ? array() : array( $is ) ) );
	}

	/**
	 * Why can this not be done?
	 *
	 * @return string
	 */
	private static function against() {
		$own = GuardNgin_Standard_Aios::read( array( 'enable_6g_firewall', 'fw_6g_block_request' ) );
		if ( ! $own['enable_6g_firewall'] || ! $own['fw_6g_block_request'] ) {
			return 'Its 6G rules are off, so nothing would run earlier. They come first.';
		}
		$real  = GuardNgin_Sight::ask( 'realpath', self::boot() );
		$old   = GuardNgin_Security_Swap::chain(); // lane security-switch: its firewall stays on until this one is proven.
		$other = array_filter(
			self::first(),
			static function ( $path ) use ( $real, $old ) {
				return self::boot() !== $path && ( '' === $old || wp_normalize_path( $path ) !== $old ) && ( ! $real || GuardNgin_Sight::ask( 'realpath', $path ) !== $real );
			}
		);
		if ( $other ) {
			return 'Another file runs before every page already: ' . basename( reset( $other ) ) . '. Only one can. Look which plugin or hosting company it belongs to.';
		}
		return self::second();
	}

	/**
	 * Is there another WordPress in this one?
	 *
	 * @return string Empty = no. Else a sentence.
	 */
	public static function second() {
		$more = array();
		foreach ( GuardNgin_Check_Security::roots() as $dir ) {
			$more = array_merge( $more, GuardNgin_Sight::glob( $dir . '*/wp-load.php' ) );
		}
		$more = array_diff( array_map( 'wp_normalize_path', $more ), array( wp_normalize_path( ABSPATH ) . 'wp-load.php' ) );
		return $more ? 'Another WordPress is in the folder "' . basename( dirname( reset( $more ) ) ) . '". The firewall would run before that one too, with the settings of this one.' : '';
	}

	/**
	 * PHP files in the public folder that do not belong to WordPress. The firewall would run before them too, and can refuse what they need.
	 *
	 * @return array Names.
	 */
	public static function strangers() {
		$out  = array();
		$skip = array( 'wp-admin', 'wp-includes', basename( WP_CONTENT_DIR ), basename( ABSPATH ), 'cgi-bin' );
		foreach ( GuardNgin_Check_Security::roots() as $dir ) {
			foreach ( GuardNgin_Sight::glob( $dir . '*.php' ) as $file ) {
				in_array( basename( $file ), self::KNOWN, true ) || $out[] = basename( $file );
			}
			foreach ( GuardNgin_Sight::glob( $dir . '*/*.php' ) as $file ) {
				$in = basename( dirname( $file ) );
				in_array( $in, $skip, true ) || 0 === strpos( $in, GuardNgin_Htaccess::TRY_DIR ) || $out[] = $in . '/';
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** @return array */
	public static function settings() {
		$why  = self::against();
		$more = $why ? array() : self::strangers();
		return array(
			'early' => ( $why ? array( 'kind' => 'show' ) : ( $more ? array( 'kind' => 'click', 'more' => 'files' ) : array( 'kind' => 'new' ) ) ) + array( 'want' => '1', 'words' => 'the firewall of All-In-One Security before every page', 'why' => $why ? $why : ( $more ? 'These are not from WordPress: ' . GuardNgin_Tools::join( $more, 5 ) . '.' : 'It protects every PHP file then.' ) ),
		);
	}

	/** @return array */
	public static function buttons() {
		return array(
			'files' => array(
				'title' => 'Set up the firewall of All-In-One Security, also for other PHP files',
				'why'   => 'It would run before other PHP files too, and it can refuse what they get. A message of a payment company to such a file is an example. Find out what these files do, and try them after the click.',
			),
		);
	}

	/**
	 * Read settings.
	 *
	 * @param array $names Names.
	 * @return array
	 */
	public static function read( $names ) {
		GuardNgin_Runner::load( 'security' );
		foreach ( self::files() as $file ) {
			if ( false === GuardNgin_Htaccess::read( $file ) ) {
				return array_fill_keys( $names, null );
			}
		}
		return array_fill_keys( $names, in_array( self::boot(), array_keys( GuardNgin_Check_Security::prepends() ), true ) ? '1' : '' );
	}

	/**
	 * The two files that can hold the line.
	 *
	 * @return array Paths.
	 */
	private static function files() {
		$dir = dirname( self::boot() ) . '/';
		return array( 'htaccess' => $dir . '.htaccess', 'ini' => $dir . '.user.ini' );
	}

	/**
	 * Which file does this server read, and what must be in it?
	 *
	 * @return array|string Key of files(), and the lines. Or why there is none.
	 */
	private static function server() {
		$sapi = (string) self::$php['sapi'];
		$u    = 'AIOWPSecurity_Block_';
		if ( 'litespeed' === $sapi ) {
			$class = $u . 'Litespeed';
		} elseif ( 'apache2handler' === $sapi ) {
			$class = $u . 'Htaccess';
		} elseif ( false !== strpos( $sapi, 'cgi' ) ) {
			if ( '.user.ini' !== self::$php['name'] ) {
				return 'PHP does not read a .user.ini on this server. Ask the hosting company to switch that on.';
			}
			$class = $u . 'Userini';
		} else {
			return 'GuardNgin does not know this kind of server.';
		}
		$file = new $class( '' );
		return array( $u . 'Userini' === $class ? 'ini' : 'htaccess', $file->get_contents() );
	}

	/**
	 * Ask PHP of the website in a folder of its own, with or without the lines. Each time a new folder: PHP remembers for minutes that a
	 * folder had no .user.ini.
	 *
	 * @param string $name Name of the file with the lines. Empty = none.
	 * @param string $text Lines.
	 * @return array|null|false What index.php there says. Null = no answer. False = an error.
	 */
	private static function trial( $name = '', $text = '' ) {
		$root = dirname( self::boot() ) . '/';
		self::sweep();
		$dir  = GuardNgin_Htaccess::TRY_DIR . strtolower( wp_generate_password( 16, false ) );
		$word = strtolower( wp_generate_password( 20, false ) );
		// It also starts WordPress, so it shows that both go together. It gives nothing away but the kind of PHP.
		$code = "<?php\nrequire " . var_export( wp_normalize_path( ABSPATH ) . 'wp-load.php', true ) . ";\nstatus_header( 200 );\necho json_encode( array( 'word' => '" . $word . "', 'sapi' => PHP_SAPI, 'name' => ini_get( 'user_ini.filename' ), 'every' => (int) ini_get( 'user_ini.cache_ttl' ), 'first' => " . var_export( self::boot(), true ) . " === ini_get( 'auto_prepend_file' ) ) );\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- writes a path as PHP.
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- the result is looked at.
		$there = @mkdir( $root . $dir, 0755 );
		foreach ( array_filter( array( 'index.php' => $code, $name => $text ), 'strlen' ) as $file => $content ) {
			$there = $there && strlen( $content ) === @file_put_contents( $root . $dir . '/' . $file, $content );
		}
		// phpcs:enable
		$is  = null;
		$end = GuardNgin_Htaccess::now() + self::TRIAL;
		while ( $there ) {
			$is = null;
			$r  = GuardNgin_Tools::get( home_url( '/' . $dir . '/?guardngin=' . wp_rand( 1000, 99999999 ) ), array( 'own_time' => true /* join 160 */, 'timeout' => 8, 'redirection' => 0 ) );
			$to = json_decode( trim( $r['body'] ), true );
			if ( is_array( $to ) && isset( $to['word'] ) && $word === $to['word'] ) {
				$is = $to;
			} elseif ( in_array( $r['code'], array( 200, 403, 404, 500 ), true ) ) {
				$is = false; // The others, like 503, say that the server has too much work.
			}
			if ( '' === $name || 500 === $r['code'] || ( $is && $is['first'] ) || GuardNgin_Htaccess::now() > $end ) {
				break;
			}
			GuardNgin_Rules::$clock ? call_user_func( GuardNgin_Rules::$clock[1], 1 ) : usleep( 1000000 );
		}
		self::sweep();
		return $is;
	}

	/**
	 * Take the folders of all trials away, with the files that GuardNgin puts there. Only one process works here, so what is left from
	 * another one belongs to one that was killed.
	 */
	private static function sweep() {
		foreach ( GuardNgin_Sight::glob( dirname( self::boot() ) . '/' . GuardNgin_Htaccess::TRY_DIR . '*', true ) as $dir ) {
			if ( false !== GuardNgin_Sight::ask( 'is_link', $dir ) ) {
				continue;
			}
			foreach ( array( '/index.php', '/.htaccess', '/.user.ini' ) as $name ) {
				is_file( $dir . $name ) && wp_delete_file( $dir . $name );
			}
			@rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- not when somebody put something there.
		}
	}

	/**
	 * Put the file there that runs first, and try the line in a folder of its own. The file alone does nothing.
	 *
	 * @param array $names Names.
	 * @param array $new   Name => value.
	 * @return string
	 */
	public static function before( $names, $new ) {
		if ( empty( $new['early'] ) ) {
			return '';
		}
		$why = self::against();
		if ( $why ) {
			return $why;
		}
		$boot = self::boot();
		if ( ! wp_is_writable( dirname( $boot ) ) ) {
			return 'WordPress may not write in the public folder.';
		}
		$is = self::trial();
		if ( ! $is ) {
			return false === $is ? 'This website does not run a new PHP file in a folder of its own, so GuardNgin could not try the firewall.' : GuardNgin_Standard::SILENT;
		}
		self::$php = $is;
		$to        = self::server();
		if ( ! is_array( $to ) ) {
			return $to;
		}
		$was  = GuardNgin_Htaccess::read( $boot );
		$text = GuardNgin_Security_Swap::is_open() ? self::text( GuardNgin_Security_Swap::chain() ) : AIOWPSecurity_Utility_Firewall::get_bootstrap_file()->get_contents(); // lane security-switch
		if ( is_string( $was ) && ! self::holds( $was ) && ! GuardNgin_Check_Security::firewall_of( $boot ) ) {
			return 'The file aios-bootstrap.php is not as the plugin writes it.';
		}
		if ( $was !== $text && ! GuardNgin_Htaccess::put( $boot, $text, $was ) ) {
			return 'The file aios-bootstrap.php could not be written.';
		}
		$is = self::trial( basename( self::files()[ $to[0] ] ), $to[1] . "\n" );
		if ( $is && $is['first'] ) {
			return '';
		}
		if ( ! array_diff( array_map( 'wp_normalize_path', self::first() ), array( GuardNgin_Security_Swap::chain() ) ) ) { // lane security-switch
			$was !== $text && GuardNgin_Htaccess::put( $boot, $was, $text );
		}
		if ( null === $is ) {
			return GuardNgin_Standard::SILENT;
		}
		return $is ? 'This server does not load a file before every page, or not in this way.' : 'In a trial folder WordPress did not work together with this firewall.';
	}

	// lane security-switch.
	/**
	 * The file that runs first, as the plugin writes it. The plugin asks PHP which other file ran first until now. That answer is another
	 * one in every process while PHP reads its settings again, so GuardNgin says it itself.
	 *
	 * @param string $old The firewall that runs before this one. Empty = none.
	 * @return string
	 */
	private static function text( $old ) {
		$text = preg_replace( '~^// Previously set auto_prepend_file\n.*?^\}\n~ms', '', AIOWPSecurity_Utility_Firewall::get_bootstrap_file()->get_contents() );
		$load = "// Previously set auto_prepend_file\nif (file_exists('$old')) {\n\tinclude_once('$old');\n}\n";
		return '' === $old ? $text : str_replace( "\$GLOBALS['aiowps_firewall_rules_path']", $load . "\$GLOBALS['aiowps_firewall_rules_path']", $text );
	}

	/**
	 * Does the file that runs first load this old firewall too?
	 *
	 * @param string $old Path.
	 * @return bool
	 */
	public static function has( $old ) {
		$is = (string) GuardNgin_Htaccess::read( self::boot() );
		return ! self::holds( $is ) && false !== strpos( $is, "include_once('$old')" );
	}

	/**
	 * Write the file that runs first again, with an old firewall in it or without one. It counts at once.
	 *
	 * @param string $old Path. Empty = without.
	 * @return bool
	 */
	public static function with( $old ) {
		if ( '' !== $old && ! GuardNgin_Security_Swap::is_early( $old ) ) {
			return false;
		}
		$was  = GuardNgin_Htaccess::read( self::boot() );
		$text = self::text( $old );
		if ( $was === $text ) {
			return true;
		}
		if ( ! is_string( $was ) || ( ! self::holds( $was ) && ! GuardNgin_Check_Security::firewall_of( self::boot() ) ) || ! GuardNgin_Htaccess::put( self::boot(), $text, $was ) ) {
			return false;
		}
		function_exists( 'opcache_invalidate' ) && opcache_invalidate( self::boot(), true );
		return true;
	}
	// end of lane security-switch.

	/**
	 * Write settings. The line comes last. On the way back this firewall goes out of aios-bootstrap.php first, which counts at once. The file
	 * itself always stays: PHP still loads it for some minutes, and every page would stop without it.
	 *
	 * @param array $values Name => value.
	 * @throws RuntimeException When a file cannot be written.
	 */
	public static function write( $values ) {
		GuardNgin_Runner::load( 'security' ); // On the way back this can be a request in which no check has run.
		self::sweep();
		$mu   = AIOWPSecurity_Utility_Firewall::get_muplugin_path();
		$load = AIOWPSecurity_Utility_Firewall::get_muplugin_file()->get_contents();
		$is   = GuardNgin_Htaccess::read( $mu );
		if ( empty( $values['early'] ) ) {
			$was = GuardNgin_Htaccess::read( self::boot() );
			$old = GuardNgin_Security_Swap::chain(); // lane fire-back
			$new = self::place( $old );
			// A place that loads the old firewall stays: PHP can still ask for it, and it does nothing when that one is gone.
			$fit = self::holds( $was ) ? '' !== $old && $was !== $new : is_string( $was ) && GuardNgin_Check_Security::firewall_of( self::boot() );
			if ( $fit && GuardNgin_Htaccess::put( self::boot(), $new, $was ) ) {
				function_exists( 'opcache_invalidate' ) && opcache_invalidate( self::boot(), true );
			}
			foreach ( self::files() as $file ) {
				$was = GuardNgin_Htaccess::read( $file );
				$new = is_string( $was ) ? preg_replace( self::BLOCK, '', $was ) : $was;
				if ( $new === $was ) {
					continue;
				}
				if ( ! is_string( $new ) || ! GuardNgin_Htaccess::put( $file, '' === trim( $new ) ? null : $new, $was ) ) {
					throw new RuntimeException( 'The line could not be taken out of ' . basename( $file ) . '.' );
				}
			}
			$is === $load && GuardNgin_Htaccess::put( $mu, null, $load );
			self::$late = 0;
			return;
		}
		list( $kind, $lines ) = self::server();
		$file                 = self::files()[ $kind ];
		$was                  = GuardNgin_Htaccess::read( $file );
		if ( ! GuardNgin_Htaccess::put( $file, preg_replace( self::BLOCK, '', (string) $was ) . $lines . "\n", $was ) ) {
			throw new RuntimeException( 'The file ' . basename( $file ) . ' could not be written.' );
		}
		self::$late = self::late( $kind );
		// For the command line, and for the day when somebody else writes that file new. It also works without it.
		is_string( $is ) || ( wp_mkdir_p( dirname( $mu ) ) && GuardNgin_Htaccess::put( $mu, $load, null ) );
	}

	/**
	 * Seconds until PHP surely reads a file again.
	 *
	 * @param string $kind Key of files().
	 * @return int
	 */
	private static function late( $kind ) {
		$every = isset( self::$php['every'] ) ? self::$php['every'] : max( 300, (int) ini_get( 'user_ini.cache_ttl' ) );
		return 'ini' === $kind ? $every + 10 : GuardNgin_Htaccess::SLOW;
	}

	/**
	 * PHP reads .user.ini only every some minutes.
	 *
	 * @param array $names Names.
	 * @return int
	 */
	public static function wait( $names ) {
		return self::$late;
	}

	/** Contact forms need this one. @return array */
	public static function pages() {
		return array( rest_url( '' ) );
	}

	/**
	 * Ask PHP of the website what it loads first.
	 *
	 * @param array $names Names.
	 * @param array $new   Name => value.
	 * @return bool|string|null
	 */
	public static function test( $names, $new ) {
		GuardNgin_Runner::load( 'php' );
		$is = GuardNgin_Check_Php::ask( 8 );
		if ( ! isset( $is['prepend'] ) ) {
			return null;
		}
		// On the way back PHP can still load the file for some minutes. This firewall is not in it any more.
		return empty( $new['early'] ) || self::boot() === $is['prepend'] ? true : 'wait';
	}
}
