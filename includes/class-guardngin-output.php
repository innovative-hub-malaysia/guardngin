<?php
/**
 * Small repairs in the finished page: what a visitor gets is changed, the pages, settings and files of the website stay as they are.
 *
 * Five switches, each an option of its own, so that "Undo" of a fix takes back exactly one of them:
 * https  = files of this website that a page loads with http:// are loaded with https://
 * still  = the first section of the home page appears without its animation (Divi), the number of that page is the value
 * videos = a video that does not play by itself is loaded when somebody plays it
 * access = two fingers can make the page larger, and screen readers find the content and the names of buttons, see GuardNgin_Output_Access.
 *          2 = without the first one
 * robot  = Divi does not load the spam check of Google that no form uses, see GuardNgin_Output_Robot
 *
 * The change happens before a page cache saves the page, so it costs nothing for the next visitor. When something is not clear,
 * the page goes out as it came. Without a switch nothing of this runs. GuardNgin_Output_Fix turns the switches on and tests them.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Output
 */
class GuardNgin_Output {

	const SWITCHES = array( 'https' => 'guardngin_out_https', 'still' => 'guardngin_out_still', 'videos' => 'guardngin_out_videos', /* lane zoom */ 'access' => 'guardngin_out_access', 'robot' => 'guardngin_out_robot' );

	/** Files that a page loads. */
	const FILES = 'jpe?g|png|gif|webp|avif|svg|ico|bmp|css|js|woff2?|ttf|otf|eot|mp4|m4v|webm|ogv|mov|mp3|m4a|ogg|wav|vtt|pdf';

	/** A page larger than this goes out as it came. */
	const LARGEST = 5000000;

	/** Timer: a plugin was switched off or deleted some minutes ago, see GuardNgin_Output_Gone. */
	const GONE = 'guardngin_plugin_gone'; // lane zoom

	/** lane 155. Timer: a round of repairs has changed what visitors get, and the saved pages are still from before. See GuardNgin_Once. */
	const DUE = 'guardngin_pages_due';

	/** Other page caches: the functions that empty them. */
	const CACHES = array( 'wp_cache_clear_cache', 'w3tc_flush_posts', 'wpfc_clear_all_cache', 'sg_cachepress_purge_cache' );

	/** What is on in this request: name => value. @var array */
	private static $on = array();

	/** Are we inside the first section of the home page? @var bool */
	private static $inside = false;

	/**
	 * Hooks. Reads only options that WordPress has loaded anyway.
	 */
	public static function init() {
		$all = wp_load_alloptions();
		foreach ( self::SWITCHES as $what => $option ) {
			if ( ! empty( $all[ $option ] ) ) {
				self::$on[ $what ] = $all[ $option ];
			}
			// Also for "Undo": the saved pages are from before.
			foreach ( array( 'add', 'update', 'delete' ) as $how ) {
				add_action( $how . '_option_' . $option, GuardNgin_Quiet::hook( array( __CLASS__, 'fresh' ) ), 10, 0 );
			}
		}
		// Every saved page says if Google may show it.
		add_action( 'update_option_blog_public', GuardNgin_Quiet::hook( array( __CLASS__, 'fresh' ) ), 10, 0 );
		// lane zoom.
		add_action( self::GONE, GuardNgin_Quiet::hook( array( __CLASS__, 'clear' ) ) );
		add_action( self::DUE, GuardNgin_Quiet::hook( array( __CLASS__, 'due' ) ) ); // lane 155
		add_action( 'activated_plugin', GuardNgin_Quiet::hook( array( __CLASS__, 'came' ) ) );
		add_action( 'rocket_after_clean_domain', GuardNgin_Quiet::hook( array( __CLASS__, 'emptied' ) ) );
		if ( isset( self::$on['robot'] ) && GuardNgin_Quiet::load( 'output-robot' ) ) {
			GuardNgin_Output_Robot::init();
		}
		if ( isset( self::$on['access'] ) ) {
			// WP Rocket leaves the small script behind the line "viewport" where it is: the first one is for the delay, the other for one file of all.
			foreach ( array( 'rocket_delay_js_exclusions' => 'guardngin-zoom', 'rocket_excluded_inline_js_content' => 'guardngin_zoom' ) as $filter => $word ) {
				add_filter(
					$filter,
					static function ( $list ) use ( $word ) {
						return is_array( $list ) ? array_merge( $list, array( $word ) ) : $list;
					}
				);
			}
		}
		if ( isset( self::$on['https'] ) || isset( self::$on['videos'] ) || isset( self::$on['access'] ) ) {
			add_action( 'template_redirect', GuardNgin_Quiet::hook( array( __CLASS__, 'start' ) ), -1000 );
		}
		if ( isset( self::$on['still'] ) ) {
			// Before WordPress makes HTML of it.
			add_filter( 'the_content', GuardNgin_Quiet::hook( array( __CLASS__, 'mark' ) ), 1 );
			add_filter( 'pre_do_shortcode_tag', GuardNgin_Quiet::hook( array( __CLASS__, 'enter' ) ), 10, 3 );
			add_filter( 'do_shortcode_tag', GuardNgin_Quiet::hook( array( __CLASS__, 'leave' ) ), 10, 3 );
			add_filter( 'et_pb_module_shortcode_attributes', GuardNgin_Quiet::hook( array( __CLASS__, 'still' ) ), 1000 );
		}
	}

	/**
	 * Is this no page for a visitor, or is somebody building it?
	 *
	 * @return bool
	 */
	private static function skip() {
		if ( is_admin() || is_feed() || is_robots() || is_trackback() || is_preview() || is_customize_preview() ) {
			return true;
		}
		foreach ( array( 'et_fb', 'et_bfb', 'elementor-preview', 'fl_builder', 'vc_editable', 'vc_action', 'ct_builder', 'bricks', 'tve', 'brizy-edit', 'breakdance' ) as $key ) {
			if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only looks if it is there.
				return true;
			}
		}
		return false;
	}

	/** Collect the page. A page cache started before this, so it saves the changed page. */
	public static function start() {
		if ( ! self::skip() ) {
			ob_start( array( __CLASS__, 'page' ) );
		}
	}

	/**
	 * The finished page.
	 *
	 * @param string $html  Page.
	 * @param int    $phase Which part of it this is.
	 * @return string
	 */
	public static function page( $html, $phase ) {
		// Something sends the page in pieces: a piece can end in the middle of a script.
		$whole = PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FINAL;
		return ( $phase & $whole ) === $whole && strlen( $html ) <= self::LARGEST && self::is_page( $html ) ? self::repaired( $html, headers_list() ) : $html;
	}

	/**
	 * Is this a whole page? Data, a list for other programs and a part of a page can hold HTML too, and some plugins send them as "text/html".
	 *
	 * @param string $html What goes out.
	 * @return bool
	 */
	public static function is_page( $html ) { // lane zoom
		return 1 === preg_match( '~^(?:\xEF\xBB\xBF|\s++|<!--(?:[^-]++|-(?!->))*+-->)*+<(?:!doctype\s++html|html)(?=[\s>])~i', $html );
	}

	/**
	 * A whole page, with what is switched on.
	 *
	 * @param string $html  Page.
	 * @param array  $lines Headers of the answer.
	 * @return string
	 */
	public static function repaired( $html, $lines ) { // lane zoom
		$rule = '';
		foreach ( $lines as $line ) {
			if ( preg_match( '~^content-length:|^content-encoding:|^content-type:(?!\s*text/html)~i', $line ) ) {
				return $html;
			}
			$rule .= 0 === stripos( $line, 'content-security-policy:' ) ? substr( $line, 24 ) . ',' : ''; // lane zoom
		}
		try {
			$html = self::change( $html, isset( self::$on['https'] ), isset( self::$on['videos'] ) );
			// lane zoom.
			if ( isset( self::$on['access'] ) && GuardNgin_Quiet::load( 'output-access' ) ) {
				$html = GuardNgin_Output_Access::change( $html, '2' !== (string) self::$on['access'] && GuardNgin_Output_Access::may( $rule ) );
			}
		} catch ( Throwable $e ) {
			return $html;
		}
		return $html;
	}

	/**
	 * May something be saved? Not when GuardNgin only looks, and not when it was switched off or deleted in this request.
	 *
	 * @return bool
	 */
	public static function may_save() { // lane zoom
		return ! ( defined( 'GUARDNGIN_READONLY' ) && GUARDNGIN_READONLY ) && ! GuardNgin_Quiet::over();
	}

	/**
	 * A plugin was switched off or deleted.
	 *
	 * @param string $file Plugin.
	 */
	public static function gone( $file ) {
		self::may_save() && GuardNgin_Quiet::load( 'output-gone' ) && GuardNgin_Output_Gone::plugin( $file );
	}

	/**
	 * A plugin is on again.
	 *
	 * @param string $file Plugin.
	 */
	public static function came( $file ) {
		self::may_save() && GuardNgin_Quiet::load( 'output-gone' ) && GuardNgin_Output_Gone::on( $file );
	}

	/** Some minutes after one has gone. */
	public static function clear() {
		self::may_save() && GuardNgin_Quiet::load( 'output-gone' ) && GuardNgin_Output_Gone::clear();
	}

	/** lane 155. A round of repairs did not come to its end. */
	public static function due() {
		self::may_save() && GuardNgin_Quiet::load( 'once' ) && GuardNgin_Once::late();
	}

	/**
	 * WP Rocket has emptied its saved pages.
	 *
	 * @param string $lang Only the pages of this language.
	 */
	public static function emptied( $lang = '' ) {
		self::may_save() && GuardNgin_Quiet::load( 'output-gone' ) && GuardNgin_Output_Gone::emptied( $lang );
	}

	/**
	 * Change a page.
	 *
	 * @param string $html   Page.
	 * @param bool   $https  Own files over https.
	 * @param bool   $videos Videos later.
	 * @return string
	 */
	public static function change( $html, $https, $videos ) {
		$https  = $https && 0 === strpos( home_url(), 'https://' ) && false !== stripos( $html, 'http://' );
		$videos = $videos && false !== stripos( $html, '<video' );
		if ( ! $https && ! $videos ) {
			return $html;
		}
		$own = '~' . self::BEFORE . 'http://' . self::own() . '(?=/' . self::ADDRESS . ')~i';
		$to  = 'https://' . self::host();
		$new = self::walk(
			$html,
			static function ( $part, $tag ) use ( $https, $videos, $own, $to ) {
				if ( $https && false !== stripos( $part, 'http://' ) ) {
					$part = (string) preg_replace( $own, $to, $part );
				}
				return $videos && 'video' === $tag && self::waits( $part ) ? (string) preg_replace( '~^<video\b~i', '$0 preload="none"', preg_replace( self::PRELOAD, '', $part ) ) : $part;
			}
		);
		return $new ? $new : $html;
	}

	/** What stands before an address in a tag or a style. */
	const BEFORE = '(?<=["\'(,\s]|&quot;|&\#039;|&\#39;|\ssrc=|\shref=)';

	/** The rest of an address of a file. */
	const ADDRESS = '[^"\'\s<>()\\\\?\#&]*\.(?:' . self::FILES . ')(?=["\'\s),?\#&>])';

	/** The word that says how much of a video is loaded at once. */
	const PRELOAD = '~\spreload(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>"\']+))?(?=[\s/>])~i';

	/** The host of this website. @return string */
	public static function host() {
		return strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/** Its host in a pattern, with and without www. @return string */
	public static function own() {
		return '(?:www\.)?' . preg_quote( preg_replace( '~^www\.~', '', self::host() ), '~' ) . '(?::80)?';
	}

	/**
	 * Go through the tags and styles of a page. Comments, scripts, and texts that a visitor reads or sends stay as they are.
	 *
	 * @param string   $html Page.
	 * @param callable $do   Gets a tag or a style and its name, gives the new one.
	 * @return string|null Null = the page could not be read.
	 */
	private static function walk( $html, $do ) {
		return preg_replace_callback(
			'~<!--.*?-->|(<script\b[^>]*+>)(.*?</script\s*>)|<(?:textarea|pre|code|template|xmp)\b.*?</(?:textarea|pre|code|template|xmp)\s*>|<style\b[^>]*+>.*?</style\s*>|<([a-z][a-z0-9-]*+)(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>~is',
			static function ( $m ) use ( $do ) {
				if ( ! empty( $m[1] ) ) {
					return $do( $m[1], 'script' ) . $m[2];
				}
				if ( empty( $m[3] ) ) {
					return 0 === stripos( $m[0], '<style' ) ? $do( $m[0], 'style' ) : $m[0];
				}
				$tag = strtolower( $m[3] );
				return in_array( $tag, array( 'input', 'option', 'button', 'form', 'select', 'meta', 'param', 'base' ), true ) ? $m[0] : $do( $m[0], $tag );
			},
			$html
		);
	}

	/**
	 * Files that this page loads without https. A link that a visitor clicks loads nothing.
	 *
	 * @param string $html Page.
	 * @return array own and other: lists of addresses.
	 */
	public static function plain( $html ) {
		$out = array( 'own' => array(), 'other' => array() );
		self::walk(
			$html,
			static function ( $part, $tag ) use ( &$out ) {
				if ( 'a' !== $tag && false !== stripos( $part, 'http://' ) ) {
					// Scripts and pages in a page have no ending that says so.
					$any = in_array( $tag, array( 'script', 'iframe' ), true ) ? '|\ssrc\s*=\s*["\']\Khttp://[^"\'\s<>]+' : '';
					preg_match_all( '~' . self::BEFORE . 'http://[^/"\'\s<>()\\\\]+/' . self::ADDRESS . $any . '~i', $part, $m );
					foreach ( $m[0] as $address ) {
						$out[ preg_match( '~^http://' . self::own() . '/~i', $address ) ? 'own' : 'other' ][] = $address;
					}
				}
				return $part;
			}
		);
		return array( 'own' => array_values( array_unique( $out['own'] ) ), 'other' => array_values( array_unique( $out['other'] ) ) );
	}

	/**
	 * Is this a video that waits for a click, but loads before it?
	 *
	 * @param string $tag Tag.
	 * @return bool
	 */
	private static function waits( $tag ) {
		return ! preg_match( '~\sautoplay\b|\spreload\s*=\s*["\']?none\b~i', $tag );
	}

	/**
	 * How many videos of a page are loaded before somebody plays them?
	 *
	 * @param string $html Page.
	 * @return int
	 */
	public static function waiting( $html ) {
		$n = 0;
		self::walk(
			$html,
			static function ( $part, $tag ) use ( &$n ) {
				$n += 'video' === $tag && self::waits( $part ) ? 1 : 0;
				return $part;
			}
		);
		return $n;
	}

	/**
	 * The first section of a Divi page that somebody can see.
	 *
	 * @param string $content Stored text of the page.
	 * @return array Place in the text, and the section. Empty = there is none.
	 */
	public static function first( $content ) {
		preg_match_all( '~\[et_pb_section\b([^\]]*)\](.*?)\[/et_pb_section\]~s', $content, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		foreach ( $m as $section ) {
			if ( ! preg_match( '~\bdisabled="on"|\bdisabled_on="on\|~', $section[1][0] ) ) {
				return array( $section[0][1], $section[0][0] );
			}
		}
		return array();
	}

	/**
	 * Mark the first section of the home page, only in this request.
	 *
	 * @param string $content Text.
	 * @return string
	 */
	public static function mark( $content ) {
		if ( ! is_front_page() || (int) get_the_ID() !== (int) self::$on['still'] || self::skip() ) {
			return $content;
		}
		$first = self::first( $content );
		return $first ? substr_replace( $content, '[et_pb_section guardngin_still="1"', $first[0], strlen( '[et_pb_section' ) ) : $content;
	}

	/**
	 * The marked section begins.
	 *
	 * @param mixed  $html Not ours.
	 * @param string $tag  Shortcode.
	 * @param mixed  $attr What stands in it.
	 * @return mixed
	 */
	public static function enter( $html, $tag, $attr ) {
		if ( 'et_pb_section' === $tag ) {
			self::$inside = is_array( $attr ) && ! empty( $attr['guardngin_still'] );
		}
		return $html;
	}

	/**
	 * A section ends.
	 *
	 * @param string $html Its HTML.
	 * @param string $tag  Shortcode.
	 * @return string
	 */
	public static function leave( $html, $tag ) {
		self::$inside = 'et_pb_section' === $tag ? false : self::$inside;
		return $html;
	}

	/**
	 * Everything in it appears at once. Also what comes from the library of Divi.
	 *
	 * @param array $props Settings of a part of the page.
	 * @return array
	 */
	public static function still( $props ) {
		if ( self::$inside && is_array( $props ) && ! empty( $props['animation_style'] ) ) {
			$props['animation_style'] = 'none';
		}
		return $props;
	}

	/** Delete the saved pages, so that visitors get the new ones. lane 155: in a round of repairs only once, at its end. */
	public static function fresh() {
		if ( class_exists( 'GuardNgin_Once', false ) && GuardNgin_Once::later() ) {
			return;
		}
		try {
			if ( function_exists( 'rocket_clean_domain' ) ) {
				// When PHP stops half-way, a later request does it: GuardNgin_Schedule::finish_clearing().
				update_option( GuardNgin_Schedule::CLEARING, time() . '|0', true );
				require_once __DIR__ . '/class-guardngin-fixes.php';
				GuardNgin_Fixes::rocket_pages();
				delete_option( GuardNgin_Schedule::CLEARING );
			}
			do_action( 'litespeed_purge_all' );
			foreach ( self::CACHES as $clear ) {
				function_exists( $clear ) ? $clear() : null;
			}
		} catch ( Throwable $e ) {
			GuardNgin_Quiet::log( $e->getMessage(), $e->getFile(), $e->getLine() );
		}
	}

	/**
	 * Is it on?
	 *
	 * @param string $what Name of a switch.
	 * @return string Its value.
	 */
	public static function on( $what ) {
		return (string) get_option( self::SWITCHES[ $what ], '' );
	}
}
