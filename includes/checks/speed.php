<?php
/**
 * Module: speed settings, compression and pictures
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-rocket-own.php'; // lane rocket-own. In the request of an update the older list of files is loaded.

/**
 * Class GuardNgin_Check_Speed
 */
class GuardNgin_Check_Speed {

	/**
	 * WP Rocket: setting => array( wanted, words, what happens otherwise ).
	 *
	 * @return array
	 */
	public static function rocket_rules() {
		return array(
			'cache_mobile'               => array( 1, 'cache for phones', '' ),
			'minify_css'                 => array( 1, 'minify CSS', '' ),
			'minify_js'                  => array( 1, 'minify JavaScript', '' ),
			'minify_concatenate_css'     => array( 0, 'combine CSS', 'fills the disk, no gain with HTTP/2' ),
			'minify_concatenate_js'      => array( 0, 'combine JavaScript', 'fills the disk and can break the contact form' ),
			'remove_unused_css'          => array( 1, 'remove unused CSS', '' ),
			'defer_all_js'               => array( 1, 'load JavaScript deferred', '' ),
			'lazyload'                   => array( 1, 'lazy load images', '' ),
			'lazyload_iframes'           => array( 1, 'lazy load iframes and videos', '' ),
			'image_dimensions'           => array( 1, 'add missing image sizes', '' ),
			'manual_preload'             => array( 1, 'preload the cache', '' ),
			'preload_links'              => array( 1, 'preload links', '' ),
			'control_heartbeat'          => array( 1, 'reduce heartbeat', '' ),
			'schedule_automatic_cleanup' => array( 1, 'clean the database every month', '' ),
		);
	}

	/**
	 * Divi settings that do the same work as WP Rocket, so they must be off.
	 *
	 * @return array
	 */
	public static function divi_off() {
		return array(
			'divi_dynamic_css'         => 'Dynamic CSS',
			'divi_critical_css'        => 'Critical CSS',
			'divi_disable_emojis'      => 'Disable WordPress Emojis',
			'divi_google_fonts_inline' => 'Improve Google Fonts Loading',
			'divi_enable_jquery_body'  => 'Defer jQuery And jQuery Migrate',
		);
	}

	/**
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'rocket', 'unused_css', 'divi', 'animation', 'home', 'autoload' );
	}

	/**
	 * WP Rocket against the table.
	 *
	 * @return array
	 */
	public static function rocket() {
		$t = 'GuardNgin_Tools';
		if ( ! $t::active( 'wp-rocket/wp-rocket.php' ) ) {
			return array( $t::item( 'speed-rocket', 'info', 'Speed settings not checked', 'GuardNgin knows the settings of WP Rocket only.' ) + array( 'unknown' => 'never' ) );
		}
		// lane cache.
		if ( self::standard() ) {
			return array_merge( self::for_team( array_merge( GuardNgin_Standard::points( 'rocket' ), GuardNgin_Standard_Rocket::look() ) ), array_values( array_filter( GuardNgin_Rocket_Own::points( false ) ) ) ); // The settings of Divi are in it too. join 160: and two that have their own way.
		}
		// end of lane cache.
		$c     = (array) get_option( 'wp_rocket_settings', array() );
		$own   = GuardNgin_Rocket_Own::points(); // lane rocket-own: it has its own points for these.
		$wrong = self::rocket_wrong( array_diff_key( $c, $own ) );
		$out   = array( $t::item( 'speed-rocket', $wrong ? 'ask' : 'ok', $wrong ? 'WP Rocket settings to change: ' . count( $wrong ) : 'WP Rocket settings', $wrong ? implode( ', ', $wrong ) . '. One group at a time, and look at the site after each one.' : '' ) );
		$out   = array_merge( $out, array_values( array_filter( $own ) ) );
		$unit  = isset( $c['purge_cron_unit'] ) && defined( (string) $c['purge_cron_unit'] ) ? (int) constant( $c['purge_cron_unit'] ) : HOUR_IN_SECONDS;
		$life  = isset( $c['purge_cron_interval'] ) ? (int) $c['purge_cron_interval'] * $unit : 0;
		$long  = ! $life || $life > 12 * HOUR_IN_SECONDS;
		$out[] = $t::item( 'speed-cache-life', $long ? 'ask' : 'ok', 'Pages stay in the cache for ' . ( $life ? round( $life / HOUR_IN_SECONDS ) . ' hours' : 'ever' ), $long ? 'Set 10 hours. Forms can fail without a message when a page is kept too long.' : '' );
		if ( ! empty( $c['delay_js'] ) ) {
			$out[] = $t::item( 'speed-delay', 'info', 'JavaScript is delayed', 'Menu, first slider, forms, WhatsApp and cookie notice must be excluded. Look at the page before you touch it.' );
		}
		return $out;
	}

	/**
	 * What only our team has to know is no point of its own: it goes along with the first point that is one.
	 *
	 * @param array $items Items. fact = only for our team.
	 * @return array Items.
	 */
	private static function for_team( $items ) {
		$facts = array_filter( $items, static function ( $i ) {
			return ! empty( $i['fact'] );
		} );
		$items = array_values( array_diff_key( $items, $facts ) );
		if ( ! $items ) {
			return array_values( $facts ); // Nothing else is known about the plugin.
		}
		if ( $facts ) {
			$items[0] += array(
				'team'  => implode( ' ', array_map( static function ( $i ) {
					return $i['title'] . '. ' . $i['detail'];
				}, $facts ) ),
				'facts' => array_column( $facts, 'title', 'id' ),
			);
		}
		return $items;
	}

	/**
	 * Lane cache: does GuardNgin compare and set WP Rocket itself?
	 *
	 * @return bool
	 */
	private static function standard() {
		return class_exists( 'GuardNgin_Standard', false ) && null !== GuardNgin_Standard::profile( 'rocket' );
	}

	/**
	 * Divi must not do the same work as WP Rocket.
	 *
	 * @return array
	 */
	public static function divi() {
		$t = 'GuardNgin_Tools';
		if ( ! $t::divi() || ! $t::active( 'wp-rocket/wp-rocket.php' ) || self::standard() ) {
			return array();
		}
		$bad = self::divi_on( (array) get_option( 'et_divi', array() ) );
		return array( $t::item( 'speed-divi', $bad ? 'ask' : 'ok', $bad ? 'Divi does the same work as WP Rocket: ' . count( $bad ) : 'Divi speed settings fit WP Rocket', $bad ? 'Turn off in Divi > Theme Options > General > Performance: ' . implode( ', ', $bad ) . '. First turn on "Remove unused CSS" in WP Rocket, or the pages become heavier.' : '' ) );
	}

	/**
	 * Divi keeps an animated part invisible until the whole page is loaded. In the first section of the home page
	 * that is the main picture, so a phone shows nothing for a while. The look of a page belongs to the client.
	 *
	 * @return array
	 */
	public static function animation() {
		$t    = 'GuardNgin_Tools';
		$page = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;
		if ( ! $t::divi() || ! $page || ! self::first_animated( $page->post_content ) ) {
			return array();
		}
		if ( (string) $page->ID === GuardNgin_Output::on( 'still' ) ) {
			// The page still has it, visitors do not see it.
			return array();
		}
		return array(
			$t::tip(
				'speed-animation',
				'The first part of the home page appears with an animation',
				'The button changes nothing on the page itself. By hand: Divi > home page > first section, and the rows and modules in it > Design > Animation > None.',
				'The first image on your home page fades or slides in. On a phone it stays empty until the whole page is loaded, so the page feels slow. GuardNgin can show it at once, without the animation. The rest of the page stays as it is.',
				'still-start'
			) + GuardNgin_Edit_Links::to( $page->ID ),
		);
	}

	/**
	 * Has the first section that a phone shows an entrance animation (Divi 4)?
	 *
	 * @param string $content Page content.
	 * @return bool
	 */
	public static function first_animated( $content ) {
		$first = GuardNgin_Output::first( $content );
		return $first && preg_match( '~\banimation_style="(?!none"|")~', $first[1] );
	}


	/**
	 * Settings that differ from the table.
	 *
	 * @param array $c WP Rocket settings.
	 * @return array Words.
	 */
	public static function rocket_wrong( $c ) {
		$wrong = array();
		foreach ( self::rocket_rules() as $k => $rule ) {
			// A version that does not know the setting has no key: nothing to judge.
			if ( isset( $c[ $k ] ) && (bool) $c[ $k ] !== (bool) $rule[0] ) {
				$wrong[] = $rule[1] . ': ' . ( $rule[0] ? 'on' : 'off' ) . ( $rule[2] ? ' (' . $rule[2] . ')' : '' );
			}
		}
		return $wrong;
	}

	/**
	 * Divi switches that are on. Not saved yet = Divi's own default, which is on for the first three.
	 *
	 * @param array $c Divi options.
	 * @return array Words.
	 */
	public static function divi_on( $c ) {
		$default = array( 'divi_dynamic_css', 'divi_critical_css', 'divi_disable_emojis', 'divi_google_fonts_inline' );
		$bad     = array();
		foreach ( self::divi_off() as $k => $words ) {
			$v = isset( $c[ $k ] ) ? $c[ $k ] : ( in_array( $k, $default, true ) ? 'on' : 'off' );
			if ( 'on' === $v || true === $v || '1' === (string) $v ) {
				$bad[] = $words;
			}
		}
		return $bad;
	}

	/**
	 * WP Rocket makes the reduced CSS on its own server. A page that waits too long loads all CSS, and is started again.
	 *
	 * @return array
	 */
	public static function unused_css() {
		// In the request that updates GuardNgin the older version has loaded its own list of files.
		require_once dirname( __DIR__ ) . '/class-guardngin-used-css.php';
		return GuardNgin_Used_Css::point();
	}

	/**
	 * Home page: compressed, and quick.
	 *
	 * @return array
	 */
	public static function home() {
		$t     = 'GuardNgin_Tools';
		$start = GuardNgin_Pace::clock(); // lane gentle: without the rest before it.
		$r     = $t::get( home_url( '/' ), array( 'decompress' => false, 'headers' => array( 'Accept-Encoding' => 'gzip, br' ) ) );
		$sec   = round( GuardNgin_Pace::clock() - $start, 2 );
		if ( 200 !== $r['code'] ) {
			return array( $t::item( 'speed-answer', 'info', 'The speed of the home page could not be read', 'The home page ' . $t::answer( $r ) . '.' ) + array( 'unknown' => 'try' ) );
		}
		$zip = isset( $r['headers']['content-encoding'] ) ? (string) $r['headers']['content-encoding'] : '';
		return array(
			$t::item( 'speed-compressed', $zip ? 'ok' : 'ask', $zip ? 'Pages arrive compressed (' . $zip . ')' : 'Pages are not compressed', $zip ? '' : 'Ask the hosting company to turn on compression (gzip or Brotli). In cPanel it is Optimize Website > Compress All Content.' ),
			$t::item( 'speed-answer', $sec > 2 ? 'ask' : 'ok', 'The home page answers in ' . $sec . ' seconds', $sec > 2 ? 'Asked by the server itself. Look at the cache first, then ask the hosting company.' : '' ),
		);
	}

	/**
	 * Settings that WordPress loads on every page.
	 *
	 * @return array
	 */
	public static function autoload() {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$in   = "autoload IN ('yes','on','auto','auto-on')";
		$size = (int) $wpdb->get_var( "SELECT SUM(LENGTH(option_value)) FROM $wpdb->options WHERE $in" ); // phpcs:ignore WordPress.DB.PreparedSQL -- fixed text.
		$big  = array();
		foreach ( $wpdb->get_results( "SELECT option_name n, LENGTH(option_value) s FROM $wpdb->options WHERE $in ORDER BY s DESC LIMIT 4" ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL -- fixed text.
			$big[] = $r->n . ' ' . $t::mb( $r->s );
		}
		return array( $t::item( 'speed-autoload', $size > 900 * KB_IN_BYTES ? 'ask' : 'ok', 'Settings loaded on every page: ' . $t::mb( $size ), 'Biggest: ' . implode( ', ', $big ) . '.' . ( $size > 900 * KB_IN_BYTES ? ' Find out which plugin they belong to. When it is gone, make a backup and ask the hosting company to delete these rows of the options table.' : '' ) ) );
	}
}
