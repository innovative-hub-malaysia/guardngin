<?php
/**
 * Module: WordPress settings
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Check_Settings
 */
class GuardNgin_Check_Settings {

	/**
	 * The check.
	 *
	 * @return array
	 */
	public static function run() {
		global $wpdb;
		$t   = 'GuardNgin_Tools';
		$out = array();

		$empty = array();
		if ( ! trim( (string) get_option( 'blogname' ) ) ) {
			$empty[] = 'site title';
		}
		$line = trim( (string) get_option( 'blogdescription' ) );
		if ( ! $line || in_array( strtolower( $line ), array( 'just another wordpress site', 'just another wordpress site.' ), true ) ) {
			$empty[] = 'tagline';
		}
		if ( ! has_site_icon() && ! ( $t::divi() && ! empty( get_option( 'et_divi' )['divi_favicon'] ) ) ) {
			$empty[] = 'site icon';
		}
		$out[] = $empty
			? $t::tip( 'settings-identity', 'Not filled in: ' . implode( ', ', $empty ), 'After a yes: Settings > General, or the theme.', 'Google and the browser tab show the name, the short description and the small icon of your website. This is still empty: ' . implode( ', ', $empty ) . '. Can you send us what you want there?' )
			: $t::item( 'settings-identity', 'ok', 'Site title, tagline and icon' );

		$out[] = self::address();

		$out[] = self::admin_email();
		if ( get_option( 'new_admin_email' ) && get_option( 'new_admin_email' ) !== get_option( 'admin_email' ) ) {
			$out[] = $t::item( 'settings-admin-email-waiting', 'ask', 'A new administration email waits for confirmation', 'Somebody must click the link in the email. Until then the old address stays.' );
		}

		$zone  = (string) get_option( 'timezone_string' );
		$gmt   = (float) get_option( 'gmt_offset' );
		$out[] = $t::item( 'settings-timezone', $zone && 'UTC' !== $zone || $gmt ? 'ok' : 'ask', 'Time zone: ' . wp_timezone_string(), $zone && 'UTC' !== $zone || $gmt ? '' : 'This looks like the first setting. Wrong time = wrong times for posts and backups.' );

		$front = (int) get_option( 'page_on_front' );
		if ( 'page' === get_option( 'show_on_front' ) ) {
			$fine  = $front && 'publish' === get_post_status( $front );
			$out[] = $t::item( 'settings-home', $fine ? 'ok' : 'ask', $fine ? 'Home page: ' . get_the_title( $front ) : 'The home page is not a published page' );
		}

		$seen  = (bool) get_option( 'blog_public' );
		$r     = $t::get( home_url( '/' ) );
		$no    = 200 === $r['code'] && (bool) ( preg_match( '~<meta[^>]+name=["\']robots["\'][^>]*noindex~i', $r['body'] ) || false !== stripos( (string) wp_json_encode( isset( $r['headers']['x-robots-tag'] ) ? $r['headers']['x-robots-tag'] : '' ), 'noindex' ) );
		$out[] = self::judge_search( $seen, 200 === $r['code'], $no );

		$out[] = self::judge_form( (string) get_option( 'permalink_structure' ) );

		$pp    = (int) get_option( 'wp_page_for_privacy_policy' );
		$fine  = $pp && 'publish' === get_post_status( $pp );
		$out[] = $fine
			? $t::item( 'settings-privacy', 'ok', 'Privacy policy page is published' )
			: $t::tip( 'settings-privacy', 'No published privacy policy page is chosen', 'Settings > Privacy. The page must also be linked in the footer.', 'There seems to be no privacy policy page on your website. Visitors who fill in a form expect one, and the law can ask for it. Do you have a text for it?' );

		$c     = array_filter(
			array(
				'pingbacks out' => (bool) get_option( 'default_pingback_flag' ),
				'pingbacks in'  => 'open' === get_option( 'default_ping_status' ),
				'comments'      => 'open' === get_option( 'default_comment_status' ),
			)
		);
		$out[] = $t::item( 'settings-comments', $c ? 'fix' : 'ok', $c ? 'On for new posts: ' . implode( ', ', array_keys( $c ) ) : 'Comments and pingbacks are off for new posts', $c ? 'Only for new posts: pages that exist do not change. Leave it on when readers write comments here.' : '', $c ? 'comments-off' : '' );
		$open  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE comment_status = 'open' AND post_status IN ('publish','inherit') AND post_type IN ('post','page','attachment','project')" );
		$wait  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->comments WHERE comment_approved = '0' AND comment_type IN ('','comment')" );
		$out[] = $open
			? $t::tip( 'settings-open-comments', 'Old posts, pages and files that still accept comments: ' . $open, 'The comment form is part of the page, so ask first. The setting for new posts does not change these.', 'Visitors can still write comments under ' . $open . ' older posts or pages, and this attracts spam. May we close the comments there?' )
			: $t::item( 'settings-open-comments', 'ok', 'No old post accepts comments' );
		if ( $wait ) {
			$out[] = $t::item( 'settings-waiting-comments', 'ask', 'Comments waiting for approval: ' . $wait, 'Usually spam. Let the owner look before you delete anything.' );
		}
		return $out;
	}

	/**
	 * Are both addresses of the website the same?
	 *
	 * @return array
	 */
	public static function address() {
		$t    = 'GuardNgin_Tools';
		$home = untrailingslashit( (string) get_option( 'home' ) );
		$site = untrailingslashit( (string) get_option( 'siteurl' ) );
		$good = $home === $site;
		if ( preg_replace( '~^https?:~i', '', $home ) !== preg_replace( '~^https?:~i', '', $site ) ) {
			return $t::item( 'settings-address', 'ask', 'Site address: ' . $home, 'WordPress address: ' . $site . '. Both should be the same.' );
		}
		if ( ! $good ) {
			return $t::item( 'settings-address', 'ok', 'Site address: ' . $home, 'WordPress address: ' . $site . '. In one of them only https is missing. "Security" says what happens with it.' );
		}
		return $t::item( 'settings-address', 'ok', 'Site address: ' . $home, 0 === stripos( $home, 'http:' ) ? 'Still with http. "Security" says what happens with https.' : '' );
	}

	/**
	 * May Google show the website?
	 *
	 * @param bool $allowed Settings > Reading allows it.
	 * @param bool $read    The home page could be read.
	 * @param bool $no      It says noindex.
	 * @return array
	 */
	public static function judge_search( $allowed, $read, $no ) {
		$t = 'GuardNgin_Tools';
		if ( $allowed && ! $read ) {
			return $t::item( 'settings-search', 'info', 'It could not be checked whether Google may show this site', 'Settings > Reading allows it, but the home page did not open for the check.' ) + array( 'unknown' => 'try' );
		}
		return $t::item( 'settings-search', $allowed && ! $no ? 'ok' : 'ask', $allowed && ! $no ? 'Google may show this site' : 'This site is hidden from Google', $allowed && ! $no ? '' : ( $allowed ? 'The home page says noindex. Look in the SEO plugin.' : 'Settings > Reading: "Discourage search engines" is ticked.' ) );
	}

	/**
	 * The form of the addresses. Another one than ours is no work for anybody: a change would break every link.
	 *
	 * @param string $form Option of WordPress, empty = plain.
	 * @return array Item.
	 */
	public static function judge_form( $form ) {
		$usual = in_array( $form, array( '/%postname%/', '/%postname%' ), true );
		return GuardNgin_Tools::item( 'settings-permalinks', $usual ? 'ok' : 'info', 'Permalinks: ' . ( $form ? $form : 'plain' ), $usual ? '' : 'The standard is Post name. Do not change it on a live site: every address would change.' );
	}

	/**
	 * The administration email belongs to the client, never to the maintenance company.
	 *
	 * @return array
	 */
	private static function admin_email() {
		$t     = 'GuardNgin_Tools';
		$mail  = strtolower( (string) get_option( 'admin_email' ) );
		$part  = substr( strrchr( $mail, '@' ), 1 );
		$test  = strtolower( (string) GuardNgin_Settings::get( 'test_email' ) );
		$ours  = $test ? array( substr( strrchr( $test, '@' ), 1 ) ) : array();
		$public = array( 'gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'icloud.com' );
		$site = preg_replace( '~^www\.~', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$own  = $part === $site || '.' . $part === substr( $site, -strlen( $part ) - 1 );
		if ( $part && in_array( $part, array_diff( $ours, $public ), true ) ) {
			// The test address belongs to who looks after the website. With the domain of the website itself, nobody knows whose it is.
			if ( $own ) {
				return $t::item( 'settings-admin-email', 'ask', 'The administration email has the domain of this website, and the address for the form tests too', 'Make sure that it is an address of the owner of the website, not of the maintenance company. Settings > General.' );
			}
			return $t::item( 'settings-admin-email', 'ask', 'The administration email has the same domain as the address for the form tests', 'It should be an address of the owner of the website, not of the maintenance company. Settings > General.' );
		}
		return $t::item( 'settings-admin-email', $own ? 'ok' : 'info', $own ? 'The administration email belongs to the domain' : 'The administration email uses another domain (' . $part . ')', $own ? '' : 'Make sure that it is an address of the owner of the website.' );
	}
}
