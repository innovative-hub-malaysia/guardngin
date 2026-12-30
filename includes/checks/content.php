<?php
/**
 * Module: missing pictures, broken links and pages nobody should see
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Content
 */
class GuardNgin_Check_Content {

	/**
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
		return array_merge( self::pictures(), self::in_pages(), self::links(), self::not_found(), self::robots(), self::tests(), self::videos() );
	}

	/**
	 * Media library entries without their file.
	 *
	 * @return array
	 */
	private static function pictures() {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$base = trailingslashit( wp_get_upload_dir()['basedir'] );
		$n    = 0;
		$gone = array();
		foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM $wpdb->postmeta WHERE meta_key = '_wp_attached_file'" ) as $r ) {
			++$n;
			if ( ! file_exists( $base . $r->meta_value ) && false === strpos( $r->meta_value, '://' ) ) {
				$gone[] = $r->meta_value;
			}
		}
		return array( $t::item( 'content-media', $gone ? 'ask' : 'ok', $gone ? 'In the media library, but the file is gone: ' . count( $gone ) : 'All ' . $n . ' media files exist', $gone ? $t::join( $gone, 6 ) . '. Look in an older backup, or ask the client.' : '' ) );
	}

	/**
	 * Pictures that a published page asks for, but that are not on the disk.
	 *
	 * @return array
	 */
	private static function in_pages() {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$up   = wp_get_upload_dir();
		$path = wp_parse_url( $up['baseurl'], PHP_URL_PATH );
		$gone = array();
		$last = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_type, post_content FROM $wpdb->posts WHERE ID > %d AND post_status = 'publish' AND post_type NOT IN ('revision','nav_menu_item') AND post_content LIKE %s ORDER BY ID LIMIT 100", $last, '%' . $wpdb->esc_like( $path . '/' ) . '%' ) );
			foreach ( $rows as $p ) {
				$last = (int) $p->ID;
				foreach ( self::files_in( $p->post_content, $path ) as $f ) {
					if ( ! file_exists( $up['basedir'] . '/' . $f ) ) {
						$gone[ $f ] = $p->post_title ? $p->post_title : $p->post_type . ' ' . $p->ID;
					}
				}
			}
		} while ( count( $rows ) === 100 );
		$list = array();
		foreach ( $gone as $f => $title ) {
			$list[] = basename( $f ) . ' (' . $title . ')';
		}
		return array( $t::item( 'content-pictures', $gone ? 'ask' : 'ok', $gone ? 'Pages that show a missing file: ' . count( $gone ) : 'No missing pictures in the pages', $gone ? $t::join( $list, 8 ) : '' ) );
	}

	/**
	 * Names of uploaded files in a text.
	 *
	 * @param string $text Content.
	 * @param string $path Path of the uploads folder in an address.
	 * @return array
	 */
	public static function files_in( $text, $path ) {
		preg_match_all( '~' . preg_quote( $path, '~' ) . '/([^"\'\s<>()\\\\|\[\]?#,]+\.(?:jpe?g|png|gif|webp|svg|avif|mp4|mov|webm|pdf))~iu', $text, $m );
		return array_values( array_unique( array_map( 'rawurldecode', isset( $m[1] ) ? $m[1] : array() ) ) );
	}

	/**
	 * Open the pages like a visitor: they must answer, show no missing file, and have no broken links.
	 *
	 * @return array
	 */
	private static function links() {
		global $wpdb;
		$t     = 'GuardNgin_Tools';
		$end   = microtime( true ) + 25;
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$up    = wp_get_upload_dir();
		$path  = (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH );
		$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );
		$ids   = $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_password = '' AND post_type IN ('" . implode( "','", array_map( 'esc_sql', $types ) ) . "') ORDER BY RAND() LIMIT 300" ); // phpcs:ignore WordPress.DB.PreparedSQL -- escaped.
		$pages = array_unique( array_merge( array_values( $t::sample_pages() ), array_filter( array_map( 'get_permalink', $ids ) ) ) );
		$links = array();
		$bad   = array();
		$gone  = array();
		$plain = array();
		$seen  = array();
		foreach ( $pages as $url ) {
			if ( microtime( true ) > $end - 8 ) {
				break;
			}
			$r              = $t::get( $url );
			$seen[ $url ]   = 1;
			if ( 200 !== $r['code'] ) {
				$bad[] = $url . ' (' . ( $r['code'] ? $r['code'] : 'no answer' ) . ')';
				continue;
			}
			foreach ( self::links_in( $r['body'], $host ) as $l ) {
				$links[ $l ] = 1;
			}
			foreach ( self::files_in( html_entity_decode( $r['body'] ), $path ) as $f ) {
				if ( ! file_exists( $up['basedir'] . '/' . $f ) ) {
					$gone[ $f ] = $url;
				}
			}
			if ( 0 === strpos( $url, 'https://' ) && preg_match( '~<(?:img|script|iframe|source|video|link)\b[^>]*\s(?:src|href)=["\'](http://[^"\']+\.(?:jpe?g|png|gif|webp|svg|js|css|mp4|woff2?)[^"\']*)~i', $r['body'], $m ) ) {
				$plain[ $m[1] ] = $url;
			}
		}
		$n = 0;
		foreach ( array_keys( array_diff_key( $links, $seen ) ) as $l ) {
			if ( microtime( true ) > $end || $n >= 60 ) {
				break;
			}
			$r = $t::get( $l, array( 'timeout' => 6, 'limit_response_size' => 2048 ) );
			++$n;
			if ( $r['code'] >= 400 && ! in_array( $r['code'], array( 403, 405, 429 ), true ) ) {
				$bad[] = $l . ' (' . $r['code'] . ')';
			}
		}
		$list = array();
		foreach ( $gone as $f => $url ) {
			$list[] = basename( $f ) . ' on ' . $url;
		}
		$read = count( $seen ) . ' of ' . count( $pages ) . ' pages opened, ' . $n . ' other links tested.';
		$out  = array( $t::item( 'content-links', $bad ? 'ask' : 'ok', $bad ? 'Broken pages or links: ' . count( $bad ) : 'No broken pages or links', ( $bad ? $t::join( $bad, 6 ) . '. ' : '' ) . $read ) );
		if ( $gone ) {
			$out[] = $t::item( 'content-shown', 'ask', 'Visitors see a missing file: ' . count( $gone ), $t::join( $list, 6 ) );
		}
		if ( $plain ) {
			$out[] = $t::item( 'content-http', 'ask', 'Pages load a file without https: ' . count( $plain ), $t::join( array_keys( $plain ), 4 ) . '. Browsers may block it.' );
		}
		return $out;
	}

	/**
	 * Links to this site.
	 *
	 * @param string $html Page.
	 * @param string $host Host.
	 * @return array
	 */
	public static function links_in( $html, $host ) {
		$bare = preg_replace( '~^www\.~', '', $host );
		preg_match_all( '~<a\b[^>]*\shref=["\']([^"\'#?]+)["\'#?]~i', $html, $m );
		$out = array();
		foreach ( $m[1] as $l ) {
			$l = html_entity_decode( trim( $l ) );
			if ( 0 === strpos( $l, '/' ) && 0 !== strpos( $l, '//' ) ) {
				$l = 'https://' . $host . $l;
			}
			if ( preg_match( '~^https?://(www\.)?' . preg_quote( $bare, '~' ) . '(/|$)~i', $l ) && ! preg_match( '~/(wp-admin|wp-login\.php|feed|cart|checkout|my-account|logout)\b|\.(jpe?g|png|gif|webp|svg|mp4|mov)$~i', $l ) ) {
				$out[] = $l;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The 404 list of the Redirection plugin, without the robots that look for holes.
	 *
	 * @return array
	 */
	private static function not_found() {
		global $wpdb;
		$t     = 'GuardNgin_Tools';
		$table = $wpdb->prefix . 'redirection_404';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array();
		}
		$list = array();
		foreach ( $wpdb->get_results( "SELECT LEFT(url, 200) u, COUNT(*) n, COUNT(DISTINCT ip) who FROM `$table` WHERE created > NOW() - INTERVAL 30 DAY GROUP BY u HAVING n >= 3 ORDER BY n DESC LIMIT 200" ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL -- own prefix.
			if ( ! self::is_scan( $r->u ) ) {
				$list[] = $r->u . ' (' . $r->n . ')';
			}
		}
		return array( $t::item( 'content-404', $list ? 'ask' : 'ok', $list ? 'Addresses that visitors do not find: ' . count( $list ) : 'No address is asked for often and not found', $list ? $t::join( $list, 8 ) . '. Add a redirect only for a real old page.' : 'Last 30 days, without robots.' ) );
	}

	/**
	 * Is this address asked for by a robot that looks for holes?
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function is_scan( $url ) {
		return 1 === preg_match( '~\.(php\d?|env|sql|zip|gz|tar|rar|bak|old|git|ya?ml|json|aspx?|jsp|cgi|ini|log|sh|swp|shtml|js|map|action|do)\b|/\.|/(wp-admin|wp-includes|wp-json|wp-login|wp-content/plugins|wp-content/themes|xmlrpc|cgi-bin|vendor|phpmyadmin|administrator|admin|backup|wordpress|wp|old|new|blog/wp|\w*wlwmanifest\.xml)(/|$)|wlwmanifest|apple-touch-icon|browserconfig|(ads|app-ads|llms|security)\.txt|author=|<|%3C|%00~i', $url );
	}

	/**
	 * Robots.txt: the sitemap line must use the address of the site.
	 *
	 * @return array
	 */
	private static function robots() {
		$t = 'GuardNgin_Tools';
		$r = $t::get( home_url( '/robots.txt' ) );
		if ( 200 !== $r['code'] ) {
			return array( $t::item( 'content-robots', 'info', 'No robots.txt', 'The address answers ' . $r['code'] . '.' ) );
		}
		if ( preg_match( '~^\s*Disallow:\s*/\s*$~mi', $r['body'] ) && preg_match( '~User-agent:\s*\*\s*[\r\n]+(?:(?!User-agent).)*?Disallow:\s*/\s*$~mis', $r['body'] ) ) {
			return array( $t::item( 'content-robots', 'ask', 'robots.txt closes the whole site for Google' ) );
		}
		preg_match_all( '~^\s*Sitemap:\s*(\S+)~mi', $r['body'], $m );
		$wrong = array_filter(
			$m[1],
			static function ( $u ) {
				return 0 !== strpos( $u, home_url( '/' ) );
			}
		);
		if ( ! $m[1] ) {
			return array( $t::item( 'content-robots', 'info', 'robots.txt has no sitemap line' ) );
		}
		return array( $t::item( 'content-robots', $wrong ? 'ask' : 'ok', $wrong ? 'robots.txt has a sitemap with another address' : 'robots.txt', $t::join( $wrong ? $wrong : $m[1], 3 ) ) );
	}

	/**
	 * Pages from the building of the site.
	 *
	 * @return array
	 */
	private static function tests() {
		global $wpdb;
		$t     = 'GuardNgin_Tools';
		$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );
		$list  = array();
		foreach ( $wpdb->get_results( "SELECT post_title, post_type FROM $wpdb->posts WHERE post_status = 'publish' AND post_password = '' AND ( post_title LIKE '%test%' OR post_title LIKE '%sample page%' OR post_title LIKE '%hello world%' OR post_title LIKE '%dummy%' OR post_title LIKE '%lorem%' ) LIMIT 100" ) as $p ) {
			if ( in_array( $p->post_type, $types, true ) && self::is_test( $p->post_title ) ) {
				$list[] = $p->post_title . ' (' . $p->post_type . ')';
			}
		}
		return array( $t::item( 'content-tests', $list ? 'ask' : 'ok', $list ? 'Test pages that visitors can see: ' . count( $list ) : 'No test pages in public', $t::join( $list ) ) );
	}

	/**
	 * Is this the title of a test page?
	 *
	 * @param string $title Title.
	 * @return bool
	 */
	public static function is_test( $title ) {
		return 1 === preg_match( '~^\W*(hello world|sample page|dummy|lorem ipsum|test(ing)?(\W*(page|post|product|form|project|\d+))*)\W*$|\btest(ing)? for\b|\bproduct test(ing)?\b|\bfor test(ing)?\b~i', $title );
	}

	/**
	 * Very big videos in the media library.
	 *
	 * @return array
	 */
	private static function videos() {
		global $wpdb;
		$t    = 'GuardNgin_Tools';
		$base = trailingslashit( wp_get_upload_dir()['basedir'] );
		$list = array();
		foreach ( $wpdb->get_col( "SELECT m.meta_value FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = '_wp_attached_file' AND p.post_mime_type LIKE 'video/%'" ) as $f ) {
			$s = is_file( $base . $f ) ? filesize( $base . $f ) : 0;
			if ( $s > 10 * MB_IN_BYTES ) {
				$list[] = basename( $f ) . ' ' . $t::mb( $s );
			}
		}
		return $list ? array( $t::item( 'content-videos', 'info', 'Videos over 10 MB: ' . count( $list ), $t::join( $list ) . '. YouTube is faster. The client decides.' ) ) : array();
	}
}
