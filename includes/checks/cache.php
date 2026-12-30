<?php
/**
 * Module: page cache and theme CSS files
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Cache
 */
class GuardNgin_Check_Cache {

	/**
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
		$t   = 'GuardNgin_Tools';
		$out = array();
		if ( $t::active( 'wp-rocket/wp-rocket.php' ) ) {
			$dropin = WP_CONTENT_DIR . '/advanced-cache.php';
			$works  = is_file( $dropin ) && false !== stripos( (string) file_get_contents( $dropin ), 'rocket' ) && defined( 'WP_CACHE' ) && WP_CACHE; // phpcs:ignore WordPress.WP.AlternativeFunctions
			$out[]  = $t::item( 'cache-works', $works ? 'ok' : 'ask', $works ? 'WP Rocket cache is on' : 'WP Rocket is active, but its cache does not work', $works ? '' : 'WP_CACHE in wp-config.php or the file advanced-cache.php is missing or belongs to another plugin.' );
			$out[]  = self::rocket();
		} else {
			$out[] = $t::item( 'cache-works', 'ask', 'WP Rocket is not active', 'Our standard cache plugin is missing.' );
		}
		if ( $t::divi() ) {
			$out[] = self::divi();
		}
		return $out;
	}

	/**
	 * Files in the minify cache that no saved page uses any more.
	 *
	 * @return array
	 */
	private static function rocket() {
		$t     = 'GuardNgin_Tools';
		$dir   = WP_CONTENT_DIR . '/cache';
		$used  = array();
		$pages = 0;
		$total = 0;
		$all   = $t::walk(
			$dir . '/wp-rocket',
			static function ( $f ) use ( &$used, &$pages, &$total ) {
				if ( ! $f->isFile() ) {
					return;
				}
				$total += $f->getSize();
				if ( 'html' !== $f->getExtension() || ! $f->getSize() ) {
					return;
				}
				++$pages;
				if ( preg_match_all( '~cache/min/([\w./-]+?\.(?:js|css))~', (string) file_get_contents( $f->getPathname() ), $m ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
					$used += array_flip( $m[1] );
				}
			},
			12
		);
		$min   = 0;
		$free  = 0;
		$all   = $t::walk(
			$dir . '/min',
			static function ( $f ) use ( &$used, &$min, &$free, $dir ) {
				$name = preg_replace( '~\.gz$~', '', substr( $f->getPathname(), strlen( $dir . '/min/' ) ) );
				if ( ! $f->isFile() || ! preg_match( '~\.(js|css)$~', $name ) ) {
					return;
				}
				$min += $f->getSize();
				if ( ! isset( $used[ $name ] ) ) {
					$free += $f->getSize();
				}
			},
			8
		) && $all;
		$text  = $pages . ' saved pages, ' . $t::mb( $total ) . '. Minified files ' . $t::mb( $min ) . ', not used any more ' . $t::mb( $free ) . '.';
		if ( $free > 300 * MB_IN_BYTES && $free > $min / 2 ) {
			return $t::item( 'cache-bloat', 'fix', 'The cache keeps files nobody uses: ' . $t::mb( $free ), $text . ' If it comes back, find the script that changes on every page, and exclude it.', 'rocket-bloat' );
		}
		return $t::item( 'cache-bloat', $all ? 'ok' : 'info', 'Cache size: ' . $t::mb( $total + $min ), $text . ( $all ? '' : ' Not all files were read, the cache is very big.' ) );
	}

	/**
	 * Divi keeps CSS files per page. Clear them together with WP Rocket, never by hand.
	 *
	 * @return array
	 */
	private static function divi() {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$dir  = WP_CONTENT_DIR . '/et-cache';
		$size = 0;
		$t::walk(
			$dir,
			static function ( $f ) use ( &$size ) {
				$size += $f->isFile() ? $f->getSize() : 0;
			},
			5
		);
		$ids  = array_filter( array_map( 'intval', array_map( 'basename', (array) glob( $dir . '/[0-9]*', GLOB_ONLYDIR ) ) ) );
		$gone = array();
		if ( $ids ) {
			$known = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE ID IN (" . implode( ',', $ids ) . ')' ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- integers.
			$gone  = array_diff( $ids, $known );
		}
		if ( $size > 300 * MB_IN_BYTES || count( $gone ) > 20 ) {
			return $t::item( 'cache-divi', 'ask', 'Divi CSS files: ' . $t::mb( $size ), count( $gone ) . ' folders belong to pages that are gone. Clear it in Divi > Theme Options > Builder > Advanced, then clear WP Rocket. Never delete the folder et-cache itself.' );
		}
		return $t::item( 'cache-divi', 'ok', 'Divi CSS files: ' . $t::mb( $size ), count( $ids ) . ' page folders.' );
	}
}
