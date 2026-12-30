<?php
/**
 * Module: speed settings, compression and pictures
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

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
			'lazyload'                   => array( 1, 'lazy load pictures', '' ),
			'lazyload_iframes'           => array( 1, 'lazy load iframes and videos', '' ),
			'image_dimensions'           => array( 1, 'add missing picture sizes', '' ),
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
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
		$t   = 'GuardNgin_Tools';
		$out = array();
		$on  = $t::active( 'wp-rocket/wp-rocket.php' );
		if ( $on ) {
			$out = array_merge( $out, self::rocket(), self::unused_css() );
		} else {
			$out[] = $t::item( 'speed-rocket', 'ask', 'WP Rocket is not active', 'Our speed settings need it.' );
		}
		if ( $t::divi() && $on ) {
			$bad   = self::divi_on( (array) get_option( 'et_divi', array() ) );
			$out[] = $t::item( 'speed-divi', $bad ? 'ask' : 'ok', $bad ? 'Divi does the same work as WP Rocket: ' . count( $bad ) : 'Divi speed settings fit WP Rocket', $bad ? 'Turn off in Divi > Theme Options > General > Performance: ' . implode( ', ', $bad ) . '. First turn on "Remove unused CSS" in WP Rocket, or the pages become heavier.' : '' );
		}
		return array_merge( $out, self::home(), self::pictures(), self::autoload() );
	}

	/**
	 * WP Rocket against the table.
	 *
	 * @return array
	 */
	private static function rocket() {
		$t     = 'GuardNgin_Tools';
		$c     = (array) get_option( 'wp_rocket_settings', array() );
		$wrong = self::rocket_wrong( $c );
		$out   = array( $t::item( 'speed-rocket', $wrong ? 'ask' : 'ok', $wrong ? 'WP Rocket settings to change: ' . count( $wrong ) : 'WP Rocket settings', $wrong ? implode( ', ', $wrong ) . '. One group at a time, and look at the site after each one.' : '' ) );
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
	 * WP Rocket makes the reduced CSS on its own server. A page that waits too long loads all CSS.
	 *
	 * @return array
	 */
	private static function unused_css() {
		global $wpdb;
		$t     = 'GuardNgin_Tools';
		$table = $wpdb->prefix . 'wpr_rucss_used_css';
		$c     = (array) get_option( 'wp_rocket_settings', array() );
		if ( empty( $c['remove_unused_css'] ) || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array();
		}
		$n = array();
		foreach ( $wpdb->get_results( "SELECT status, COUNT(*) n, SUM( modified < UTC_TIMESTAMP() - INTERVAL 1 HOUR ) old FROM `$table` GROUP BY status" ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL -- own prefix.
			$n[ $r->status ] = $r;
		}
		$done   = isset( $n['completed'] ) ? (int) $n['completed']->n : 0;
		$failed = isset( $n['failed'] ) ? (int) $n['failed']->n : 0;
		$stuck  = 0;
		foreach ( array( 'pending', 'in-progress', 'to-submit' ) as $s ) {
			$stuck += isset( $n[ $s ] ) ? (int) $n[ $s ]->old : 0;
		}
		return array( $t::item( 'speed-used-css', $failed + $stuck ? 'ask' : 'ok', 'Reduced CSS is ready for ' . $done . ' pages', $failed + $stuck ? $failed . ' failed and ' . $stuck . ' wait for more than an hour. These pages load all CSS. A firewall may block the service of WP Rocket.' : '' ) );
	}

	/**
	 * Home page: compressed, and quick.
	 *
	 * @return array
	 */
	private static function home() {
		$t     = 'GuardNgin_Tools';
		$start = microtime( true );
		$r     = $t::get( home_url( '/' ), array( 'decompress' => false, 'headers' => array( 'Accept-Encoding' => 'gzip, br' ) ) );
		$sec   = round( microtime( true ) - $start, 2 );
		if ( 200 !== $r['code'] ) {
			return array();
		}
		$zip = isset( $r['headers']['content-encoding'] ) ? (string) $r['headers']['content-encoding'] : '';
		return array(
			$t::item( 'speed-compressed', $zip ? 'ok' : 'ask', $zip ? 'Pages arrive compressed (' . $zip . ')' : 'Pages are not compressed', $zip ? '' : 'Turn it on in the hosting panel: Optimize Website > Compress All Content.' ),
			$t::item( 'speed-answer', $sec > 2 ? 'ask' : 'ok', 'The home page answers in ' . $sec . ' seconds', $sec > 2 ? 'Asked by the server itself. Look at the cache first, then at the hosting.' : '' ),
		);
	}

	/**
	 * Large pictures without a WebP copy next to them.
	 *
	 * @return array
	 */
	private static function pictures() {
		$t    = 'GuardNgin_Tools';
		$n    = 0;
		$no   = 0;
		$size = 0;
		$all  = $t::walk(
			wp_get_upload_dir()['basedir'],
			static function ( $f ) use ( &$n, &$no, &$size ) {
				if ( $f->isFile() && $f->getSize() > 100 * KB_IN_BYTES && preg_match( '~(?<!\.bk)\.(jpe?g|png)$~i', $f->getFilename() ) ) {
					++$n;
					$p = $f->getPathname();
					if ( ! is_file( $p . '.webp' ) && ! is_file( preg_replace( '~\.\w+$~', '.webp', $p ) ) ) {
						++$no;
						$size += $f->getSize();
					}
				}
			},
			12
		);
		return array( $t::item( 'speed-webp', $no ? 'info' : 'ok', $no ? 'Large pictures without a WebP copy: ' . $no . ' of ' . $n : 'Large pictures have a WebP copy', ( $no ? $t::mb( $size ) . ' in pictures over 100 KB. ' : '' ) . ( $all ? '' : 'Not everything was read, the folder is very big.' ) ) );
	}

	/**
	 * Settings that WordPress loads on every page.
	 *
	 * @return array
	 */
	private static function autoload() {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$in   = "autoload IN ('yes','on','auto','auto-on')";
		$size = (int) $wpdb->get_var( "SELECT SUM(LENGTH(option_value)) FROM $wpdb->options WHERE $in" ); // phpcs:ignore WordPress.DB.PreparedSQL -- fixed text.
		$big  = array();
		foreach ( $wpdb->get_results( "SELECT option_name n, LENGTH(option_value) s FROM $wpdb->options WHERE $in ORDER BY s DESC LIMIT 4" ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL -- fixed text.
			$big[] = $r->n . ' ' . $t::mb( $r->s );
		}
		return array( $t::item( 'speed-autoload', $size > 900 * KB_IN_BYTES ? 'ask' : 'ok', 'Settings loaded on every page: ' . $t::mb( $size ), 'Biggest: ' . implode( ', ', $big ) . '.' ) );
	}
}
