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
		$out[] = $t::item( 'settings-identity', $empty ? 'ask' : 'ok', $empty ? 'Not filled in: ' . implode( ', ', $empty ) : 'Site title, tagline and icon' );

		$home  = untrailingslashit( (string) get_option( 'home' ) );
		$site  = untrailingslashit( (string) get_option( 'siteurl' ) );
		$good  = $home === $site && 0 === strpos( $home, 'https://' );
		$out[] = $t::item( 'settings-address', $good ? 'ok' : 'ask', 'Site address: ' . $home, $good ? '' : 'WordPress address: ' . $site . '. Both should be the same and start with https.' );

		$out[] = self::admin_email();
		if ( get_option( 'new_admin_email' ) && get_option( 'new_admin_email' ) !== get_option( 'admin_email' ) ) {
			$out[] = $t::item( 'settings-admin-email-waiting', 'ask', 'A new administration email waits for confirmation', 'The client must click the link in the email. Until then the old address stays.' );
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
		$no    = 200 === $r['code'] && ( preg_match( '~<meta[^>]+name=["\']robots["\'][^>]*noindex~i', $r['body'] ) || false !== stripos( (string) wp_json_encode( isset( $r['headers']['x-robots-tag'] ) ? $r['headers']['x-robots-tag'] : '' ), 'noindex' ) );
		$out[] = $t::item( 'settings-search', $seen && ! $no ? 'ok' : 'ask', $seen && ! $no ? 'Google may show this site' : 'This site is hidden from Google', $seen && ! $no ? '' : ( $seen ? 'The home page says noindex. Look in the SEO plugin.' : 'Settings > Reading: "Discourage search engines" is ticked.' ) );

		$perm  = (string) get_option( 'permalink_structure' );
		$out[] = $t::item( 'settings-permalinks', '/%postname%/' === $perm || '/%postname%' === $perm ? 'ok' : 'ask', 'Permalinks: ' . ( $perm ? $perm : 'plain' ), '/%postname%/' === $perm || '/%postname%' === $perm ? '' : 'The standard is Post name. Do not change it on a live site: every address would change.' );

		$pp    = (int) get_option( 'wp_page_for_privacy_policy' );
		$fine  = $pp && 'publish' === get_post_status( $pp );
		$out[] = $t::item( 'settings-privacy', $fine ? 'ok' : 'ask', $fine ? 'Privacy policy page is published' : 'No published privacy policy page is chosen', $fine ? '' : 'Settings > Privacy. The page must also be linked in the footer.' );

		$c     = array_filter(
			array(
				'pingbacks out' => (bool) get_option( 'default_pingback_flag' ),
				'pingbacks in'  => 'open' === get_option( 'default_ping_status' ),
				'comments'      => 'open' === get_option( 'default_comment_status' ),
			)
		);
		$out[] = $t::item( 'settings-comments', $c ? 'fix' : 'ok', $c ? 'On for new posts: ' . implode( ', ', array_keys( $c ) ) : 'Comments and pingbacks are off for new posts', $c ? 'Leave comments on only when the client uses them, such as reviews or a blog with readers.' : '', $c ? 'comments-off' : '' );
		$open  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE comment_status = 'open' AND post_status IN ('publish','inherit') AND post_type IN ('post','page','attachment','project')" );
		$wait  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->comments WHERE comment_approved = '0' AND comment_type IN ('','comment')" );
		$out[] = $t::item( 'settings-open-comments', $open ? 'ask' : 'ok', $open ? 'Old posts, pages and files that still accept comments: ' . $open : 'No old post accepts comments', $open ? 'The setting for new posts does not change these.' : '' );
		if ( $wait ) {
			$out[] = $t::item( 'settings-waiting-comments', 'ask', 'Comments waiting for approval: ' . $wait, 'Usually spam. Show the client before you delete anything.' );
		}
		return $out;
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
		$ours  = array();
		foreach ( array( 'alert_email', 'test_email' ) as $k ) {
			$a = strtolower( (string) GuardNgin_Settings::get( $k ) );
			if ( $a ) {
				$ours[] = substr( strrchr( $a, '@' ), 1 );
			}
		}
		$public = array( 'gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'icloud.com' );
		if ( $part && in_array( $part, array_diff( $ours, $public ), true ) ) {
			return $t::item( 'settings-admin-email', 'ask', 'The administration email is ours', 'It must be an address of the client. Settings > General.' );
		}
		$site = preg_replace( '~^www\.~', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$own  = $part === $site || '.' . $part === substr( $site, -strlen( $part ) - 1 );
		return $t::item( 'settings-admin-email', $own ? 'ok' : 'info', $own ? 'The administration email belongs to the domain' : 'The administration email uses another domain (' . $part . ')', $own ? '' : 'Make sure that it is an address of the client.' );
	}
}
