<?php
/**
 * Divi 4: the files that its main script needs come before it. lane divi-order.
 *
 * Divi prints its main script first and the small libraries for counters, galleries, sliders and videos some places later. Its start
 * waits for jQuery( ready ). With "defer" on all files, which WP Rocket and others add, that moment comes as soon as the main script
 * has run, also when a library is still on its way. Then the start stops with an error ("easyPieChart is not a function"), and what
 * should appear after it stays hidden. Without an error the same is lost quietly: no swipe, a video with the wrong height.
 *
 * Here only the order changes. WordPress prints what a script depends on before it, so the libraries that the page loads anyway
 * become something that the main script depends on. No file, no setting and no saved value changes.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Divi_Order
 */
class GuardNgin_Divi_Order {

	/** The main script of Divi, js/scripts.min.js. */
	const MAIN = 'divi-custom-script';

	/**
	 * What its start uses, and Divi or WordPress prints later. Not in the list: the scripts for motion effects and sticky parts, which
	 * start by themselves, and "et-jquery-visible-viewport", which depends on the main script. Of the player only the library: the
	 * script "wp-mediaelement" starts players by itself, and that stays after Divi. Not the map of Google either: the whole page would
	 * wait for a file from another server.
	 */
	const NEEDED = array( 'easypiechart', 'magnific-popup', 'salvattore', 'fitvids', 'jquery-mobile', 'fittext', 'mediaelement' );

	/** Hooks. */
	public static function init() {
		// Divi adds scripts until the footer (wp_footer, 10). WordPress prints at 10 of this one.
		add_action( 'wp_print_footer_scripts', GuardNgin_Quiet::hook( array( __CLASS__, 'order' ) ), 9 );
	}

	/**
	 * Is Divi 4 the theme, or the parent theme? Divi 5 was made anew and is left alone.
	 *
	 * @return bool
	 */
	public static function is_divi() {
		return 'divi' === strtolower( (string) get_template() ) && ! ( defined( 'ET_CORE_VERSION' ) && (int) ET_CORE_VERSION > 4 );
	}

	/** Right before the scripts of the footer are printed. */
	public static function order() {
		if ( ! self::is_divi() || GuardNgin_Output::skip() || ( function_exists( 'et_core_is_fb_enabled' ) && et_core_is_fb_enabled() ) ) {
			return;
		}
		$all = wp_scripts();
		if ( ! isset( $all->registered[ self::MAIN ] ) || ! wp_script_is( self::MAIN, 'enqueued' ) || wp_script_is( self::MAIN, 'done' ) ) {
			return;
		}
		$main = $all->registered[ self::MAIN ];
		foreach ( self::NEEDED as $name ) {
			if ( ! in_array( $name, (array) $main->deps, true ) && wp_script_is( $name, 'enqueued' ) && ! wp_script_is( $name, 'done' ) && self::is_free( $all->registered, $name ) ) {
				$main->deps[] = $name;
			}
		}
	}

	/**
	 * Can the main script depend on this one? Not when it needs the main script itself. And not when something that it needs is unknown:
	 * WordPress prints no such script, and then it would not print the main script either.
	 *
	 * @param array    $known Registered scripts.
	 * @param string   $name  Script.
	 * @param string[] $seen  Scripts that were looked at.
	 * @return bool
	 */
	private static function is_free( $known, $name, &$seen = array() ) {
		if ( isset( $seen[ $name ] ) ) {
			return true;
		}
		$seen[ $name ] = true;
		if ( self::MAIN === $name || ! isset( $known[ $name ] ) ) {
			return false;
		}
		foreach ( (array) $known[ $name ]->deps as $one ) {
			if ( ! self::is_free( $known, $one, $seen ) ) {
				return false;
			}
		}
		return true;
	}
}
