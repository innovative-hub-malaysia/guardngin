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
	 * The parts of the check, in order.
	 *
	 * @return array
	 */
	public static function steps() {
		return array( 'plugin', 'rocket', 'divi' );
	}

	/**
	 * Is the page cache on?
	 *
	 * @return array
	 */
	public static function plugin() {
		$t = 'GuardNgin_Tools';
		if ( ! $t::active( 'wp-rocket/wp-rocket.php' ) ) {
			return array( $t::item( 'cache-works', 'ask', 'WP Rocket is not active', 'GuardNgin can only check the cache of WP Rocket. Install it, or make sure that another cache works.' ) );
		}
		$dropin = WP_CONTENT_DIR . '/advanced-cache.php';
		$works  = is_file( $dropin ) && false !== stripos( (string) file_get_contents( $dropin ), 'rocket' ) && defined( 'WP_CACHE' ) && WP_CACHE; // phpcs:ignore WordPress.WP.AlternativeFunctions
		return array( $t::item( 'cache-works', $works ? 'ok' : 'ask', $works ? 'WP Rocket cache is on' : 'WP Rocket is active, but its cache does not work', $works ? '' : 'Another cache plugin may be in the way: switch that off. Then switch WP Rocket off and on again under Plugins, because that writes its settings again. If this does not help, ask the hosting company to make wp-config.php and the folder wp-content writable.' ) );
	}

	/**
	 * Files in the minify cache that no saved page uses any more.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function rocket( $job ) {
		$t = 'GuardNgin_Tools';
		if ( ! $t::active( 'wp-rocket/wp-rocket.php' ) ) {
			return array();
		}
		$dir        = WP_CONTENT_DIR . '/cache';
		$job->data += array( 'page_at' => '', 'min_at' => '', 'used' => array(), 'pages' => 0, 'total' => 0, 'min' => 0, 'free' => 0 );
		$all        = $t::walk(
			$dir . '/wp-rocket',
			static function ( $f ) use ( $job ) {
				if ( ! $f->isFile() ) {
					return;
				}
				$job->data['total'] += $f->getSize();
				if ( 'html' !== $f->getExtension() || ! $f->getSize() ) {
					return;
				}
				++$job->data['pages'];
				if ( preg_match_all( '~cache/min/([\w./-]+?\.(?:js|css))~', (string) file_get_contents( $f->getPathname() ), $m ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
					$job->data['used'] += array_flip( $m[1] );
				}
			},
			$job->data['page_at']
		) && $t::walk(
			$dir . '/min',
			static function ( $f ) use ( $job, $dir ) {
				$name = preg_replace( '~\.gz$~', '', substr( $f->getPathname(), strlen( $dir . '/min/' ) ) );
				if ( ! preg_match( '~\.(js|css)$~', $name ) || ! $f->isFile() ) {
					return;
				}
				$job->data['min'] += $f->getSize();
				if ( ! isset( $job->data['used'][ $name ] ) ) {
					$job->data['free'] += $f->getSize();
				}
			},
			$job->data['min_at']
		);
		if ( ! $all ) {
			return null;
		}
		$d    = $job->data;
		$text = $d['pages'] . ' saved pages, ' . $t::mb( $d['total'] ) . '. Minified files ' . $t::mb( $d['min'] ) . ', not used any more ' . $t::mb( $d['free'] ) . '.';
		if ( $d['free'] > 300 * MB_IN_BYTES && $d['free'] > $d['min'] / 2 ) {
			return array( $t::item( 'cache-bloat', 'fix', 'The cache keeps files nobody uses: ' . $t::mb( $d['free'] ), $text . ' If it comes back, find the script that changes on every page, and exclude it.', 'rocket-bloat' ) );
		}
		return array( $t::item( 'cache-bloat', 'ok', 'Cache size: ' . $t::mb( $d['total'] + $d['min'] ), $text ) );
	}

	/**
	 * Divi keeps CSS files per page. Clear them together with WP Rocket, never by hand.
	 *
	 * @param GuardNgin_Job $job Place.
	 * @return array|null
	 */
	public static function divi( $job ) {
		global $wpdb;
		$t = 'GuardNgin_Tools';
		if ( ! $t::divi() ) {
			return array();
		}
		$dir        = WP_CONTENT_DIR . '/et-cache';
		$job->data += array( 'at' => '', 'size' => 0 );
		$all        = $t::walk(
			$dir,
			static function ( $f ) use ( $job ) {
				$job->data['size'] += $f->isFile() ? $f->getSize() : 0;
			},
			$job->data['at']
		);
		if ( ! $all ) {
			return null;
		}
		$size = $job->data['size'];
		$ids  = array_filter( array_map( 'intval', array_map( 'basename', (array) glob( $dir . '/[0-9]*', GLOB_ONLYDIR ) ) ) );
		$gone = array();
		if ( $ids ) {
			$known = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE ID IN (" . implode( ',', $ids ) . ')' ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- integers.
			$gone  = array_diff( $ids, $known );
		}
		if ( $size > 300 * MB_IN_BYTES || count( $gone ) > 20 ) {
			return array( $t::item( 'cache-divi', 'ask', 'Divi CSS files: ' . $t::mb( $size ), count( $gone ) . ' folders belong to pages that are gone. Clear it in Divi > Theme Options > Builder > Advanced, then clear WP Rocket. Never delete the folder et-cache itself.' ) );
		}
		return array( $t::item( 'cache-divi', 'ok', 'Divi CSS files: ' . $t::mb( $size ), count( $ids ) . ' page folders.' ) );
	}
}
