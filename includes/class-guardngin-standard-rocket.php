<?php
/**
 * The standard settings of WP Rocket: what GuardNgin_Standard has to know about them.
 *
 * WP Rocket does part of its work only when a person saves its page in wp-admin: the small file that answers before WordPress is
 * there, the lines in .htaccess, the cleaning of old files. GuardNgin does that here itself, so that every file changes in one step. The lines
 * in .htaccess are first tried in a folder of their own.
 *
 * Every step is tested with the address that visitors use, because WP Rocket leaves an address with an unknown ending as it is. The page is
 * compared with the same page without WP Rocket (?nowprocket, an address that WP Rocket itself offers).
 *
 * GuardNgin sets all of it on every website and looks at it in every check, whoever has set it before (the owner, 2 January 2027). What a browser
 * does with the page nobody sees here. So each step is tested alone, the report tells our team to look at the website once, and what a person
 * takes back with Undo stays like that on this website.
 *
 * join 160: two settings are not here, because GuardNgin_Rocket_Own sets them on every website, with a look of its own before it: one file for
 * all CSS, and the missing sizes of images.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-fix-log.php';

/**
 * Class GuardNgin_Standard_Rocket
 */
class GuardNgin_Standard_Rocket extends GuardNgin_Standard_Profile {

	/** Its main file, and the option with its settings. */
	const PLUGIN = 'wp-rocket/wp-rocket.php';
	const OPTION = 'wp_rocket_settings';

	/** Option: a test that is not finished. */
	const TEST = 'guardngin_rocket_test';

	/** Seconds: so long one part of the test may take in a request, and so long the whole test. After 120 the frame says that the server did not follow. */
	const SOFT = 7;
	const LONG = 90;

	/** Pages stay saved for this time. A form carries a key that WordPress accepts for 12 to 24 hours. */
	const LIFE = '10 HOUR_IN_SECONDS';

	/** These change the lines in .htaccess. The CDN is not here at all: GuardNgin_Rocket_Look knows if somebody has an account for it. */
	const LINES = array( 'cache_mobile', 'do_caching_mobile_files', 'cache_webp' );

	/** These change CSS and JavaScript files that WP Rocket has made. */
	const FILES = array( 'minify_css', 'minify_js', 'minify_concatenate_css', 'minify_concatenate_js', 'remove_unused_css', 'async_css' );

	/** Settings of Divi: they do the same work as WP Rocket. True = on as long as nobody has saved it. */
	const DIVI = array(
		'divi_dynamic_css'         => array( 'Dynamic CSS', true ),
		'divi_critical_css'        => array( 'Critical CSS', true ),
		'divi_disable_emojis'      => array( 'Disable WordPress Emojis', true ),
		'divi_google_fonts_inline' => array( 'Improve Google Fonts Loading', true ),
		'divi_enable_jquery_body'  => array( 'Defer jQuery And jQuery Migrate', false ),
	);

	/** A setting that WP Rocket knows only since this version. An older one has nothing to compare. */
	const SINCE = array( 'preload_links' => '3.7', 'delay_js' => '3.7', 'remove_unused_css' => '3.9', 'host_fonts_locally' => '3.18', 'auto_preload_fonts' => '3.19' );

	/** Option: time of the newest work that somebody has looked at. */
	const LOOKED = 'guardngin_rocket_looked';

	/** What a visitor can see, and GuardNgin sets by itself. */
	const SEEN = array( 'minify_concatenate_js', 'minify_css', 'delay_js', 'lazyload', 'lazyload_iframes', 'host_fonts_locally', 'auto_preload_fonts', 'remove_unused_css', 'minify_js', 'defer_all_js' );

	/** The mark on a page that keeps WP Rocket from loading its JavaScript after the page. */
	const KEEP = '_rocket_exclude_defer_all_js';

	/** @return string */
	public static function name() {
		return 'WP Rocket';
	}

	/** @return bool The owner, 2 January 2027: like UpdraftPlus, whoever has set it. */
	public static function firm() {
		return true;
	}

	/** @return bool */
	public static function visible() {
		return true;
	}

	/** @return string */
	public static function ready() {
		if ( ! GuardNgin_Tools::active( self::PLUGIN ) ) {
			return 'WP Rocket is not active.';
		}
		if ( is_multisite() ) {
			return 'In a network of websites GuardNgin does not change WP Rocket.';
		}
		if ( ! defined( 'WP_ROCKET_VERSION' ) || ! function_exists( 'get_rocket_option' ) || ! defined( 'WP_ROCKET_CONFIG_PATH' ) || ! function_exists( 'get_rocket_config_file' ) || ! function_exists( 'rocket_clean_domain' ) ) {
			return 'WP Rocket did not start in this request, or this version works in another way.';
		}
		if ( ! function_exists( 'rocket_valid_key' ) || ! rocket_valid_key() ) {
			// It works only in part then, and when its settings are saved it takes its lines out of .htaccess.
			return 'WP Rocket has no valid licence on this website.';
		}
		return GuardNgin_Cache_Swap::is_open() ? 'GuardNgin is changing the cache plugin at the moment.' : '';
	}

	/**
	 * The settings as they are saved now.
	 *
	 * @return array|null Null = they cannot be read.
	 */
	private static function saved() {
		$s = GuardNgin_Lock::fresh( self::OPTION );
		return is_array( $s ) && ! empty( $s['version'] ) ? $s : null;
	}

	/** @return array */
	public static function settings() {
		$s     = (array) self::saved();
		$on    = static function ( $name ) use ( $s ) {
			return ! empty( $s[ $name ] );
		};
		$https = 0 === strpos( (string) get_option( 'home' ), 'https://' ) && 0 === strpos( (string) get_option( 'siteurl' ), 'https://' );
		$all   = array(
			'cache_mobile'            => array( 'want' => 1, 'kind' => 'safe', 'step' => 'cache', 'words' => 'save pages for phones too', 'why' => 'Most visitors come with a phone.' ),
			'do_caching_mobile_files' => array( 'want' => 1, 'kind' => 'safe', 'step' => 'cache', 'words' => 'save the pages for phones apart from those for computers', 'why' => 'Some designs send another page to a phone.', 'good' => static function ( $is ) use ( $on ) {
				return $is || $on( 'cache_mobile' ); // It works with one page for both already.
			} ),
			'life'                    => array( 'want' => self::LIFE, 'kind' => 'safe', 'step' => 'cache', 'words' => 'how long a page stays saved', 'why' => 'A form in an older page can refuse the visitor without a message.', 'good' => static function ( $is ) {
				$hours = self::hours( $is );
				return $hours > 0 && $hours <= 12;
			}, 'say' => static function ( $is ) {
				$hours = self::hours( $is );
				return $hours > 0 ? round( $hours, 1 ) . ' hours' : 'for ever';
			} ),
			'manual_preload'          => array( 'want' => 1, 'kind' => 'safe', 'step' => 'cache', 'words' => 'save the pages before the first visitor asks for them', 'why' => 'Nobody has to wait for the first copy.' ),
			'minify_concatenate_js'   => array( 'want' => 0, 'kind' => 'new', 'words' => 'put all JavaScript into one file', 'why' => 'It fills the disk, and it can stop a contact form.' ),
			'minify_css'              => array( 'want' => 1, 'kind' => 'new', 'words' => 'make CSS files smaller', 'why' => 'Pages load faster.' ),
			'delay_js'                => array( 'want' => 0, 'kind' => 'new', 'words' => 'hold JavaScript back until the visitor moves', 'why' => 'Menus, sliders, forms and chat buttons start late or not at all.' ),
			'lazyload'                => array( 'want' => 1, 'kind' => 'new', 'words' => 'load an image only when the visitor comes near it', 'why' => 'The first part of a page appears sooner.' ),
			'lazyload_iframes'        => array( 'want' => 1, 'kind' => 'new', 'words' => 'load maps and videos only when the visitor comes near them', 'why' => 'The first part of a page appears sooner.' ),
			'preload_links'           => array( 'want' => 1, 'kind' => 'new', 'words' => 'load the next page when the mouse is on its link', 'why' => 'The next page opens at once.' ),
			'control_heartbeat'       => array( 'want' => 1, 'kind' => 'new', 'words' => 'let WordPress ask the server less often', 'why' => 'Open tabs in wp-admin cost the server less.' ),
			'cache_webp'              => array( 'want' => 0, 'kind' => 'new', 'words' => 'save every page a second time for WebP images', 'why' => 'GuardNgin lets the server send the smaller images, with the same address. So the second copy is for nothing.' ),
			'varnish_auto_purge'      => array( 'want' => 0, 'kind' => 'show', 'words' => 'the add-on for Varnish', 'why' => 'It is only for a server with Varnish. Has this one it?' ),
			// WP Rocket writes the address of the website into the files of the fonts. A browser does not load an http address on an https page.
			'host_fonts_locally'      => array( 'want' => $https ? 1 : 0, 'kind' => 'new', 'words' => 'keep Google Fonts on the website itself', 'why' => $https ? 'The browser of the visitor does not have to ask Google.' : 'The address under Settings > General begins with http, so browsers do not load these fonts. Change the address to https first.' ),
			'auto_preload_fonts'      => array( 'want' => $https ? 1 : 0, 'kind' => 'new', 'words' => 'load the fonts of the first part of a page early', 'why' => $https ? 'The text appears in the right font at once.' : 'The address under Settings > General begins with http. Change it to https first.' ),
			'remove_unused_css'       => array( 'want' => 1, 'kind' => 'new', 'step' => 'css', 'words' => 'load only the CSS that a page needs', 'why' => 'On most websites this makes the largest difference.' ),
			'async_css'               => array( 'want' => 0, 'kind' => 'new', 'step' => 'css', 'words' => 'load CSS after the page', 'why' => 'It does not work together with "only the CSS that a page needs".' ),
		);
		if ( GuardNgin_Tools::divi() ) {
			foreach ( self::DIVI as $name => $one ) {
				$all[ $name ] = array( 'want' => 0, 'kind' => 'new', 'step' => 'css', 'words' => 'Divi: ' . $one[0], 'why' => 'WP Rocket does this already.' );
			}
		}
		$all['minify_js']    = array( 'want' => 1, 'kind' => 'new', 'words' => 'make JavaScript files smaller', 'why' => 'Pages load faster.' );
		$all['defer_all_js'] = array( 'want' => 1, 'kind' => 'new', 'words' => 'load JavaScript after the page', 'why' => 'The text of a page appears sooner.' );
		foreach ( self::SINCE as $name => $version ) {
			if ( ! array_key_exists( $name, $s ) && defined( 'WP_ROCKET_VERSION' ) && version_compare( WP_ROCKET_VERSION, $version, '<' ) ) {
				unset( $all[ $name ] );
			}
		}
		return $all;
	}

	/**
	 * Hours of a value of "life".
	 *
	 * @param string $is Such as "10 HOUR_IN_SECONDS".
	 * @return float
	 */
	private static function hours( $is ) {
		$is   = explode( ' ', (string) $is ) + array( '', 'HOUR_IN_SECONDS' );
		$unit = array( 'MINUTE_IN_SECONDS' => 1 / 60, 'HOUR_IN_SECONDS' => 1, 'DAY_IN_SECONDS' => 24 );
		return (float) $is[0] * ( isset( $unit[ $is[1] ] ) ? $unit[ $is[1] ] : 1 );
	}

	/**
	 * The part of the checks that shows these points. It is checked again after a work.
	 *
	 * @return string
	 */
	public static function part() {
		return 'speed:rocket';
	}

	/** @return array No setting has one any more. History can hold lines of them, and their Undo needs the names. */
	public static function buttons() {
		return array(
			'css' => array(
				'title' => 'Let WP Rocket load only the CSS that a page needs',
				'why'   => 'Pages get much smaller. WP Rocket makes the new CSS on its own server, page by page, so it comes in the next minutes. Something can look wrong after that, and GuardNgin cannot see it. After about 15 minutes, look at the menu, the forms, the sliders and the windows that open with a click, on a computer and on a phone. History has an Undo.',
			),
			'js'  => array(
				'title' => 'Let WP Rocket make JavaScript files smaller and load them after the page',
				'why'   => 'The text of a page appears sooner. What needs its script earlier can stop working, and GuardNgin cannot see it. After the click, try the menu, the forms and the sliders, on a computer and on a phone. Pages with a Divi gallery stay as they are. History has an Undo.',
			),
		);
	}

	/**
	 * Lines of History: what GuardNgin has set by itself, a visitor can see it, and nobody has looked at it yet.
	 *
	 * @return array
	 */
	private static function unseen() {
		$looked = (int) get_option( self::LOOKED );
		return array_filter(
			GuardNgin_Fix_Log::log(),
			static function ( $l ) use ( $looked ) {
				return 'standard-rocket' === $l['fix'] && 'automatic' === $l['by'] && $l['ok'] && ! $l['undone'] && $l['time'] > $looked && array_intersect_key( (array) $l['new'], array_flip( self::SEEN ) );
			}
		);
	}

	/**
	 * One point after such a work, until a person has looked.
	 *
	 * @return array Items.
	 */
	public static function look() {
		$lines = self::unseen();
		if ( ! $lines ) {
			return array();
		}
		$names = array();
		foreach ( $lines as $l ) {
			$names += array_intersect_key( (array) $l['new'], array_flip( self::SEEN ) );
		}
		$words = array();
		foreach ( array_intersect_key( self::settings(), $names ) as $s ) {
			$words[] = $s['words'] . ( $s['want'] ? '' : ' (off)' );
		}
		return array( GuardNgin_Tools::item( 'standard-rocket-look', 'ask', 'GuardNgin has set WP Rocket: ' . wp_date( 'j F Y', end( $lines )['time'] ), 'Look at the home page, a slider, background images and one form, on a computer and on a phone. GuardNgin has tested the pages, but it cannot see what a browser shows. New is: ' . implode( ', ', $words ) . '. Something looks wrong? History has an Undo.', 'rocket-looked' ) + array( 'who' => 'team', 'fact' => true ) );
	}

	/**
	 * A person has looked.
	 *
	 * @return array ok, message.
	 */
	public static function looked() {
		$lines = self::unseen();
		$lines && update_option( self::LOOKED, end( $lines )['time'], false );
		return array( 'ok' => true, 'message' => 'Noted: somebody has looked at the website with the new settings of WP Rocket.' );
	}

	/**
	 * Are the settings still those of a new installation?
	 *
	 * @return bool
	 */
	public static function fresh() {
		$s = self::saved();
		if ( ! $s ) {
			return false;
		}
		$new = array( 'cache_mobile' => 1, 'do_caching_mobile_files' => 1, 'cache_webp' => 0, 'cache_logged_user' => 0, 'purge_cron_interval' => 10, 'defer_all_js' => 0, 'async_css' => 0, 'lazyload' => 0, 'lazyload_iframes' => 0, 'lazyload_youtube' => 0, 'image_dimensions' => 0, 'minify_css' => 1, 'minify_js' => 1, 'minify_concatenate_css' => 0, 'minify_concatenate_js' => 0, 'manual_preload' => 1, 'control_heartbeat' => 1, 'delay_js' => 0, 'remove_unused_css' => 0, 'host_fonts_locally' => 0, 'auto_preload_fonts' => 0, 'database_revisions' => 0, 'schedule_automatic_cleanup' => 0, 'do_cloudflare' => 0 );
		foreach ( $new as $name => $value ) {
			if ( isset( $s[ $name ] ) ? (int) $s[ $name ] !== $value : 0 !== $value ) {
				return false;
			}
		}
		foreach ( array( 'cache_reject_uri', 'cache_reject_cookies', 'cache_reject_ua', 'cache_query_strings', 'cache_purge_pages', 'exclude_css', 'exclude_js', 'exclude_inline_js', 'exclude_defer_js', 'delay_js_exclusions', 'exclude_lazyload', 'remove_unused_css_safelist', 'preload_excluded_uri', 'cdn_cnames' ) as $name ) {
			if ( ! empty( $s[ $name ] ) ) {
				return false; // Somebody has made an exception.
			}
		}
		return true;
	}

	/**
	 * Read settings.
	 *
	 * @param array $names Names.
	 * @return array
	 */
	public static function read( $names ) {
		$s    = self::saved();
		$divi = array_intersect( $names, array_keys( self::DIVI ) ) ? GuardNgin_Lock::fresh( 'et_divi', array() ) : array();
		$out  = array();
		foreach ( $names as $name ) {
			if ( null === $s ) {
				$out[ $name ] = null;
			} elseif ( 'life' === $name ) {
				$out[ $name ] = ( isset( $s['purge_cron_interval'] ) ? (int) $s['purge_cron_interval'] : 0 ) . ' ' . ( isset( $s['purge_cron_unit'] ) ? $s['purge_cron_unit'] : 'HOUR_IN_SECONDS' );
			} elseif ( isset( self::DIVI[ $name ] ) ) {
				$is           = is_array( $divi ) && isset( $divi[ $name ] ) ? $divi[ $name ] : self::DIVI[ $name ][1];
				$out[ $name ] = 'on' === $is || true === $is || '1' === (string) $is ? 1 : 0;
			} else {
				$out[ $name ] = empty( $s[ $name ] ) ? 0 : 1; // A box in WP Rocket that was never touched is off.
			}
		}
		return $out;
	}

	/**
	 * Pages with a gallery of Divi that still load their JavaScript after the page. Divi's script needs the file of the gallery then, and
	 * sometimes runs before it.
	 *
	 * @return int[] Ids.
	 */
	private static function galleries() {
		global $wpdb;
		if ( ! GuardNgin_Tools::divi() ) {
			return array();
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value NOT IN ( '', '0' ) WHERE p.post_status IN ('publish','private') AND p.post_type NOT IN ('revision','et_pb_layout','et_header_layout','et_body_layout','et_footer_layout') AND ( p.post_content LIKE %s OR p.post_content LIKE %s ) AND m.meta_id IS NULL ORDER BY p.ID LIMIT 500", self::KEEP, '%[et_pb_gallery%', '%wp:divi/gallery%' ) );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Is there a gallery in a header, a footer or a body of the Divi Theme Builder? It is on many pages then.
	 *
	 * @return bool
	 */
	private static function gallery_everywhere() {
		global $wpdb;
		return GuardNgin_Tools::divi() && (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_status = 'publish' AND post_type IN ('et_header_layout','et_body_layout','et_footer_layout') AND ( post_content LIKE %s OR post_content LIKE %s )", '%[et_pb_gallery%', '%wp:divi/gallery%' ) ) > 0;
	}

	/**
	 * Write settings.
	 *
	 * @param array $values Name => value.
	 */
	public static function write( $values ) {
		$divi = array_intersect_key( $values, self::DIVI );
		if ( $divi ) {
			$d = GuardNgin_Lock::fresh( 'et_divi', array() );
			$d = is_array( $d ) ? $d : array();
			foreach ( $divi as $name => $value ) {
				$d[ $name ] = $value ? 'on' : 'off';
			}
			update_option( 'et_divi', $d );
		}
		if ( ! empty( $values['defer_all_js'] ) ) {
			// A page that gets a gallery later is for GuardNgin_Rocket_Look. Without this setting the mark means nothing, so it can stay after an Undo.
			foreach ( self::galleries() as $id ) {
				update_post_meta( $id, self::KEEP, 1 );
			}
		}
		$s = self::saved();
		$v = array_diff_key( $values, self::DIVI );
		if ( ! $v || null === $s ) {
			return;
		}
		foreach ( $v as $name => $value ) {
			if ( 'life' === $name ) {
				list( $s['purge_cron_interval'], $s['purge_cron_unit'] ) = explode( ' ', $value );
				$s['purge_cron_interval']                                = (int) $s['purge_cron_interval'];
			} else {
				$s[ $name ] = (int) (bool) $value;
			}
		}
		if ( isset( $v['remove_unused_css'] ) || isset( $v['async_css'] ) ) {
			// The switch above these two on the page of WP Rocket.
			$s['optimize_css_delivery'] = (int) ( ! empty( $s['remove_unused_css'] ) || ! empty( $s['async_css'] ) );
		}
		self::save( $s );
	}

	/**
	 * Lane back: which of its lists of what it leaves alone are empty now? After it was deleted they can come back.
	 *
	 * @param array $lists See GuardNgin_Return::LISTS.
	 * @return array Those of them.
	 */
	public static function lost( $lists ) {
		$s = self::saved();
		return null === $s ? array() : array_diff_key( $lists, array_filter( $s ) );
	}

	/**
	 * Lane back: write such lists.
	 *
	 * @param array $lists Name => entries.
	 */
	public static function give( $lists ) {
		$s = self::saved();
		if ( null !== $s && $lists ) {
			self::save( $lists + $s );
			self::files( false );
			self::clean();
		}
	}

	/**
	 * Lane back: is the home page as good as before? As a visitor gets it, twice, so that it comes from the cache once.
	 *
	 * @param array|null $was What this function said before the change. Null = it is before the change.
	 * @return array|string|null What the page is. With $was: empty = as before, else what is worse. Null = no answer.
	 */
	public static function home( $was = null ) {
		$from      = GuardNgin_Htaccess::now();
		$t         = GuardNgin_Page_Test::start( $was, array( 'home' => home_url( '/' ) ), true );
		$t['seen'] = GuardNgin_Page_Test::FILES; // Only the page. These lists make no new files.
		do {
			$r = GuardNgin_Page_Test::go( $t );
		} while ( null === $r && GuardNgin_Htaccess::now() - $from < 12 );
		return $t['no'] < GuardNgin_Page_Test::TRIES ? $r : null;
	}

	/**
	 * Save its settings, and nothing else.
	 *
	 * @param array $s All of them.
	 */
	private static function save( $s ) {
		// WP Rocket changes more than it was given: with all plugins loaded it writes the rule for the login page in another way, and then the
		// login page gets saved. So only the names of its files and its licence come from it.
		$own  = array_flip( array( 'minify_css_key', 'minify_js_key', 'consumer_key', 'consumer_email', 'secret_key', 'license' ) );
		$only = static function ( $new ) use ( $s, $own ) {
			return is_array( $new ) ? array_intersect_key( $new, $own ) + $s : $s;
		};
		add_filter( 'pre_update_option_' . self::OPTION, $only, PHP_INT_MAX );
		// WP Rocket would write its files and its lines in .htaccess now, without a trial, and a file that is only half there stops the whole
		// website. after() does all of this in one step for each file.
		$hook = 'update_option_' . self::OPTION;
		$has  = remove_action( $hook, 'rocket_after_save_options', 10 );
		add_filter( 'rocket_disable_htaccess', '__return_true', 999 );
		add_filter( 'rocket_generate_advanced_cache_file', '__return_false', 999 );
		try {
			update_option( self::OPTION, $s );
		} finally {
			remove_filter( 'pre_update_option_' . self::OPTION, $only, PHP_INT_MAX );
			remove_filter( 'rocket_disable_htaccess', '__return_true', 999 );
			remove_filter( 'rocket_generate_advanced_cache_file', '__return_false', 999 );
			$has && add_action( $hook, 'rocket_after_save_options', 10, 2 );
		}
	}

	/**
	 * The class that fetches the files of Google Fonts.
	 *
	 * @return string
	 */
	private static function fonts() {
		require_once __DIR__ . '/class-guardngin-rocket-fonts.php';
		return 'GuardNgin_Rocket_Fonts';
	}

	/**
	 * Try new lines for .htaccess first. And a gallery that is on every page. And the files of Google Fonts come before the setting.
	 *
	 * @param array $names Names.
	 * @param array $new   Name => value.
	 * @return string
	 */
	public static function before( $names, $new ) {
		// lane back: fonts. The key is the same when it goes on in another request.
		$key   = self::key( $new );
		$test  = GuardNgin_Lock::fresh( self::TEST );
		$fonts = isset( $test['fonts'], $test['for'] ) && $test['for'] === $key ? $test['fonts'] : null;
		$why   = empty( $new['host_fonts_locally'] ) ? '' : self::fonts()::fetch( $fonts );
		update_option( self::TEST, array( 'for' => $key ) + ( empty( $fonts['links'] ) && 'wait' !== $why ? array() : array( 'fonts' => $fonts ) ), false );
		if ( $why ) {
			return $why;
		}
		if ( ! empty( $new['defer_all_js'] ) && self::gallery_everywhere() ) {
			return 'A template of Divi has a gallery, so it is on many pages. With this setting it sometimes stands still.';
		}
		if ( ! array_intersect( $names, self::LINES ) ) {
			return '';
		}
		$text = self::with_lines( $new );
		if ( null === $text ) {
			return '';
		}
		$is = GuardNgin_Htaccess::try_lines(
			explode( "\n", trim( $text[2] ) ),
			static function () {
				return true;
			}
		);
		return $is ? '' : ( null === $is ? GuardNgin_Standard::SILENT : 'The server does not accept the lines of WP Rocket for it in the file .htaccess.' );
	}

	/**
	 * The .htaccess with the lines of WP Rocket for these settings.
	 *
	 * @param array $new Settings that are not saved yet.
	 * @return array|null Content of now, new content, the lines. Null = nothing to change: they are the same, or WP Rocket has none there.
	 */
	private static function with_lines( $new = array() ) {
		$file = GuardNgin_Headers::file();
		$text = GuardNgin_Htaccess::is_nginx() || ! function_exists( 'get_rocket_htaccess_marker' ) ? null : GuardNgin_Htaccess::read( $file );
		$find = '~^# BEGIN WP Rocket\b.*?^# END WP Rocket\b[^\r\n]*~ms';
		if ( ! is_string( $text ) || ! preg_match( $find, $text, $m ) ) {
			return null;
		}
		$as = array();
		foreach ( $new as $name => $value ) {
			$as[ $name ] = static function () use ( $value ) {
				return $value;
			};
			add_filter( 'pre_get_rocket_option_' . $name, $as[ $name ], 999 );
		}
		try {
			$lines = "# BEGIN WP Rocket\n" . trim( (string) get_rocket_htaccess_marker() ) . "\n# END WP Rocket";
		} finally {
			foreach ( $as as $name => $f ) {
				remove_filter( 'pre_get_rocket_option_' . $name, $f, 999 );
			}
		}
		$same = static function ( $a ) {
			// The first line has the version of WP Rocket in it.
			return preg_replace( '~\s+~', ' ', (string) preg_replace( '~^# (?:BEGIN|END) WP Rocket[^\r\n]*~m', '', $a ) );
		};
		return $same( $lines ) === $same( $m[0] ) ? null : array( $text, str_replace( $m[0], $lines, $text ), $lines );
	}

	/**
	 * What WP Rocket does when a person saves its page.
	 *
	 * @param array $names Names.
	 * @return string Empty = done, else what did not work.
	 */
	public static function after( $names ) {
		if ( array_intersect( $names, array_keys( self::DIVI ) ) && is_callable( array( 'ET_Core_PageResource', 'remove_static_resources' ) ) ) {
			ET_Core_PageResource::remove_static_resources( 'all', 'all' );
		}
		$why = self::files( (bool) array_intersect( $names, self::LINES ) );
		if ( $why ) {
			return $why;
		}
		$new = array_intersect( $names, self::LINES ) ? self::with_lines() : null;
		if ( $new ) {
			$why = GuardNgin_Htaccess::timed(
				static function () use ( $new ) {
					return GuardNgin_Htaccess::change(
						GuardNgin_Headers::file(),
						$new[0],
						$new[1],
						static function () {
							// These lines were good in a folder of their own. The frame waits until the server surely follows them, and looks at the pages.
							$code = GuardNgin_Htaccess::ask( home_url( '/' ), 1 )['code'];
							return 200 === $code ? true : ( $code >= 500 ? false : null );
						}
					);
				}
			);
			if ( '' !== $why ) {
				return 'The lines of WP Rocket in the file .htaccess could not be changed.';
			}
		}
		if ( array_intersect( $names, self::FILES ) && function_exists( 'rocket_clean_minify' ) ) {
			rocket_clean_minify();
		}
		if ( array_intersect( $names, array_merge( array( 'minify_css', 'minify_concatenate_css', 'remove_unused_css' ), array_keys( self::DIVI ) ) ) && get_rocket_option( 'remove_unused_css' ) ) {
			self::new_css();
		}
		self::clean();
		do_action( 'rocket_options_changed', self::saved() ); // As WP Rocket does it. Its first new page is made then.
		$t = GuardNgin_Lock::fresh( self::TEST );
		update_option( self::TEST, array( 'from' => GuardNgin_Htaccess::now() + self::wait( $names ) ) + ( is_array( $t ) ? array_intersect_key( $t, array( 'for' => 1, 'fonts' => 1 ) ) : array() ), false );
		return '';
	}

	/**
	 * The two kinds of files that WP Rocket reads before WordPress is there: advanced-cache.php, and its settings for each address.
	 *
	 * @param bool $early Also advanced-cache.php.
	 * @return string Empty = done.
	 */
	private static function files( $early ) {
		list( $files, $text ) = get_rocket_config_file();
		function_exists( 'rocket_init_config_dir' ) && rocket_init_config_dir();
		$all = $files && $text ? array_fill_keys( $files, $text ) : array();
		if ( $early ) {
			// Its own function works only once in a request, and there can be a way back.
			$box = apply_filters( 'rocket_container', null );
			$own = is_object( $box ) && method_exists( $box, 'has' ) && $box->has( 'advanced_cache' ) ? $box->get( 'advanced_cache' ) : null;
			if ( ! is_callable( array( $own, 'get_advanced_cache_content' ) ) ) {
				return 'This version of WP Rocket writes the file advanced-cache.php in another way.';
			}
			$all[ WP_CONTENT_DIR . '/advanced-cache.php' ] = $own->get_advanced_cache_content();
		}
		foreach ( $all as $file => $text ) {
			if ( ! self::put( $file, (string) $text ) ) {
				return 'The server does not let GuardNgin change the files of WP Rocket.';
			}
		}
		return '';
	}

	/**
	 * Write a PHP file in one step, see GuardNgin_Htaccess::put(). A killed PHP leaves the old one or the new one, never half of it.
	 *
	 * @param string $file Path.
	 * @param string $text Content.
	 * @return bool
	 */
	private static function put( $file, $text ) {
		$was = GuardNgin_Htaccess::read( $file );
		if ( $was === $text ) {
			return true;
		}
		// A link: the file behind it can belong to another website.
		if ( false === $was || GuardNgin_Sight::ask( 'is_link', $file ) ) {
			return false;
		}
		GuardNgin_Rules::tail( '.php' );
		try {
			if ( ! GuardNgin_Htaccess::put( $file, $text, $was ) ) {
				return false;
			}
		} finally {
			GuardNgin_Rules::tail( '' );
		}
		foreach ( GuardNgin_Sight::glob( $file . '.*.gn-tmp.php' ) as $left ) {
			// Of a PHP that was killed.
			GuardNgin_Sight::ask( 'filemtime', $left ) < time() - HOUR_IN_SECONDS && GuardNgin_Htaccess::put( $left, null, GuardNgin_Htaccess::read( $left ) );
		}
		function_exists( 'wp_opcache_invalidate' ) && wp_opcache_invalidate( $file, true );
		return true;
	}

	/** The reduced CSS of every page is made from its CSS files. When these change, it has to come new. WP Rocket does that by itself for the fonts. */
	private static function new_css() {
		$box = apply_filters( 'rocket_container', null );
		$css = is_object( $box ) && method_exists( $box, 'has' ) && $box->has( 'rucss_admin_subscriber' ) ? $box->get( 'rucss_admin_subscriber' ) : null;
		if ( is_callable( array( $css, 'delete_used_css_rows' ) ) ) {
			$css->delete_used_css_rows();
		}
	}

	/** Take all saved pages away. WP Rocket does that only once in a request, and there can be more than one step in it. */
	private static function clean() {
		unset( $GLOBALS['wp_actions']['rocket_after_clean_domain'] );
		if ( function_exists( '_rocket_get_cache_dirs' ) ) {
			_rocket_get_cache_dirs( '', '', true );
		}
		rocket_clean_domain();
	}

	/**
	 * A server can follow a new .htaccess late.
	 *
	 * @param array $names Names.
	 * @return int
	 */
	public static function wait( $names ) {
		return array_intersect( $names, self::LINES ) && ! GuardNgin_Htaccess::is_nginx() ? 12 : 0;
	}

	/**
	 * Are the pages that visitors get as good as those without WP Rocket, with all their CSS and JavaScript files? One page of each kind, and
	 * one with a gallery.
	 *
	 * @param array $names Names.
	 * @param array $new   Name => value that must work now.
	 * @return bool|string|null
	 */
	public static function test( $names, $new ) {
		$key = self::key( $new );
		$now = GuardNgin_Htaccess::now();
		$t   = GuardNgin_Lock::fresh( self::TEST );
		$t   = is_array( $t ) ? $t : array();
		if ( isset( $t['from'] ) && $now < $t['from'] ) {
			return 'wait'; // The server can still use the old .htaccess: a good page says nothing.
		}
		if ( isset( $t['say'], $t['key'] ) && $t['key'] === $key ) {
			return $t['say']; // The frame wants to hear it twice, without a "wait" between.
		}
		$back = ! isset( $t['for'] ) || $t['for'] !== $key;
		if ( ! isset( $t['test'], $t['key'] ) || $t['key'] !== $key ) {
			$t = ( isset( $t['key'] ) && $t['key'] === $key ? $t : array() ) + array( 'key' => $key, 'end' => $now + self::LONG, 'pages' => self::sample( $names, $new ) ) + array_intersect_key( $t, array( 'for' => 1, 'fonts' => 1 ) );
			$t['test'] = GuardNgin_Page_Test::start( null, self::plain( $t['pages'] ) );
		}
		$soft                      = GuardNgin_Page_Test::$soft;
		GuardNgin_Page_Test::$soft = min( $soft, self::SOFT ); // The frame looks at the website too in the same request.
		try {
			$r = GuardNgin_Page_Test::go( $t['test'] );
			if ( is_array( $r ) ) {
				$t['test'] = GuardNgin_Page_Test::start( $r, $t['pages'], true );
				if ( $back ) {
					// With the old settings a file could be missing before too. That is not for this test.
					$t['test']['seen'] = GuardNgin_Page_Test::FILES;
				}
				$r = GuardNgin_Page_Test::go( $t['test'] );
			} elseif ( is_string( $r ) && null === $t['test']['was'] ) {
				$r = false; // The home page is not good without WP Rocket either: nothing to compare with.
			}
		} finally {
			GuardNgin_Page_Test::$soft = $soft;
		}
		$keep = array_intersect_key( $t, array( 'for' => 1, 'fonts' => 1 ) );
		if ( '' === $r && ! empty( $new['host_fonts_locally'] ) && isset( $t['fonts']['links'] ) && ! self::fonts()::good( array_keys( $t['fonts']['links'] ) ) ) {
			// The pages were opened just now, and their fonts still come from Google.
			$r    = GuardNgin_Standard::FONTS;
			$keep = $t = array( 'say' => $r ) + array_diff_key( $t, array( 'test' => 1 ) );
		} elseif ( is_string( $r ) && '' !== $r ) {
			// Once can be a page in the middle of a change, so all of it is asked again.
			$r    = empty( $t['bad'] ) ? null : 'With this setting: ' . lcfirst( $r );
			$t    = array( 'bad' => 1, 'say' => $r ) + $t;
			$keep = $t = array_diff_key( $t, null === $r ? array( 'test' => 1, 'say' => 1 ) : array( 'test' => 1 ) );
		}
		$go = null === $r && $now < $t['end'];
		update_option( self::TEST, $go ? $t : $keep, false );
		return $go ? 'wait' : ( '' === $r ? true : ( false === $r ? null : $r ) );
	}

	/**
	 * A short name for values: which test is it?
	 *
	 * @param array $new Name => value.
	 * @return string
	 */
	private static function key( $new ) {
		ksort( $new );
		return md5( (string) wp_json_encode( $new ) );
	}

	/**
	 * The pages for the test.
	 *
	 * @param array $names Names.
	 * @param array $new   Name => value.
	 * @return array Name => address.
	 */
	private static function sample( $names, $new ) {
		global $wpdb;
		$out = GuardNgin_Tools::sample_pages();
		if ( array_intersect( $names, array( 'cache_mobile', 'do_caching_mobile_files' ) ) ) {
			$out += array( 'phone' => home_url( '/' ) );
		}
		if ( ! empty( $new['defer_all_js'] ) && GuardNgin_Tools::divi() ) {
			$id   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_type = 'page' AND post_content LIKE %s ORDER BY ID LIMIT 1", '%[et_pb_gallery%' ) );
			$out += $id ? array( 'gallery' => get_permalink( $id ) ) : array();
		}
		return $out;
	}

	/**
	 * The same pages without WP Rocket.
	 *
	 * @param array $pages Name => address.
	 * @return array
	 */
	private static function plain( $pages ) {
		return array_map(
			static function ( $url ) {
				return add_query_arg( 'nowprocket', '1', $url );
			},
			$pages
		);
	}
}
