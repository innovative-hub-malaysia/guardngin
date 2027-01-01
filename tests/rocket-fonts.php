<?php
/**
 * The class of WP Rocket that fetches Google Fonts, for the tests: the same names, and the same things happen in the same order. Written for
 * these tests, not a copy.
 *
 * @package GuardNgin
 */

namespace WP_Rocket\Engine\Media\Fonts;

class Filesystem {
	public function hash_to_path( $hash ) {
		return $hash[0] . '/' . $hash[1] . '/' . $hash[2] . '/' . substr( $hash, 3 );
	}

	/** The CSS, then every font that is not here yet. Of an answer only the first bytes count. One that does not come keeps its address at Google. */
	public function write_font_css( $url, $provider ) {
		$dir = WP_ROCKET_CACHE_ROOT_PATH . 'fonts/' . get_current_blog_id() . '/' . $provider . '/';
		$css = $this->get( html_entity_decode( $url ) );
		if ( '' === $css ) {
			return false;
		}
		preg_match_all( '~url\((https://[^)]+)\)~', $css, $m );
		foreach ( $m[1] as $font ) {
			$name = (string) parse_url( $font, PHP_URL_PATH );
			if ( ! preg_match( '~\.woff2$~', $name ) ) {
				continue;
			}
			$at = $dir . 'fonts' . $name;
			if ( ! is_file( $at ) ) {
				$is = $this->get( $font );
				if ( 0 !== strpos( $is, 'wOF2' ) ) {
					continue;
				}
				is_dir( dirname( $at ) ) || mkdir( dirname( $at ), 0777, true );
				file_put_contents( $at, in_array( basename( $at ), $GLOBALS['srf']['cut'], true ) ? substr( $is, 0, 20 ) : $is ); // The disk is full.
			}
			$css = str_replace( $font, 'https://www.example.com/wp-content/cache/fonts/1/google-fonts/fonts' . $name, $css );
		}
		$to = $dir . 'css/' . $this->hash_to_path( md5( $url ) ) . '.css';
		is_dir( dirname( $to ) ) || mkdir( dirname( $to ), 0777, true );
		return (bool) file_put_contents( $to, $css );
	}

	private function get( $url ) {
		$r = wp_safe_remote_get( $url );
		// An answer of a filter has its code where WordPress has it, one of the stub has it on top.
		return is_wp_error( $r ) || 200 !== ( $r['response']['code'] ?? $r['code'] ) ? '' : $r['body'];
	}
}
