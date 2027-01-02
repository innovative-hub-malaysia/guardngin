<?php
/**
 * Module: WordPress settings
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-guardngin-site.php';

// lane 153. In the request that updates GuardNgin, guardngin.php is still the one of the version before.
require_once dirname( __DIR__ ) . '/class-guardngin-bar.php';

/**
 * Class GuardNgin_Check_Settings
 */
class GuardNgin_Check_Settings {

	/** Option: a sign of the new administration email that waits (not the address), and since when GuardNgin knows it. */
	const WAITING = 'guardngin_waiting';

	/** After this time nobody will click any more by himself. */
	const PATIENCE = 3 * DAY_IN_SECONDS;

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
			? $t::tip( 'settings-identity', 'Not filled in: ' . implode( ', ', $empty ), 'Settings > General, or the theme.', 'Google and the browser tab show the name, the short description and the small icon of your website. This is still empty: ' . implode( ', ', $empty ) . '.' ) + GuardNgin_Edit_Links::at( 'options-general.php', 'Open the settings' )
			: $t::item( 'settings-identity', 'ok', 'Site title, tagline and icon' );

		$out[] = self::address();

		$out[] = self::admin_email();
		$wait  = self::waiting();
		$out   = array_merge( $out, $wait ? array( $wait ) : array() );

		$zone  = (string) get_option( 'timezone_string' );
		$gmt   = (float) get_option( 'gmt_offset' );
		$set   = $zone && 'UTC' !== $zone || $gmt;
		$out[] = $t::item( 'settings-timezone', $set ? 'ok' : 'ask', 'Time zone: ' . wp_timezone_string(), $set ? '' : 'This looks like the first setting. Wrong time = wrong times for posts and backups. Choose your city in Settings > General.' ) + ( $set ? array() : GuardNgin_Edit_Links::at( 'options-general.php', 'Open the settings' ) );

		$front = (int) get_option( 'page_on_front' );
		if ( 'page' === get_option( 'show_on_front' ) ) {
			$fine  = $front && 'publish' === get_post_status( $front );
			$out[] = $t::item( 'settings-home', $fine ? 'ok' : 'ask', $fine ? 'Home page: ' . get_the_title( $front ) : 'The home page is not a published page' ) + ( $fine ? array() : GuardNgin_Edit_Links::at( 'options-reading.php', 'Choose the home page' ) );
		}

		$seen  = (bool) get_option( 'blog_public' );
		$r     = $t::get( home_url( '/' ) );
		$no    = 200 === $r['code'] && ( self::says_no( $r['body'] ) || false !== stripos( (string) wp_json_encode( isset( $r['headers']['x-robots-tag'] ) ? $r['headers']['x-robots-tag'] : '' ), 'noindex' ) );
		$out[] = self::judge_search( $seen, 200 === $r['code'], $no );

		$out[] = self::judge_form( (string) get_option( 'permalink_structure' ) );

		$pp    = (int) get_option( 'wp_page_for_privacy_policy' );
		$fine  = $pp && 'publish' === get_post_status( $pp );
		$out[] = $fine
			? $t::item( 'settings-privacy', 'ok', 'Privacy policy page is published' )
			: ( GuardNgin_Privacy::item() ?? $t::tip( 'settings-privacy', 'No published privacy policy page is chosen', 'Settings > Privacy. The page must also be linked in the footer.', 'There seems to be no privacy policy page on your website. Visitors who fill in a form expect one, and the law can ask for it.' ) + GuardNgin_Edit_Links::at( 'options-privacy.php', 'Choose the page' ) );

		$out[] = GuardNgin_Comments::point(); // lane calm: with comments of readers a person decides.
		GuardNgin_Bar::save(); // lane 153
		$wait  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->comments WHERE comment_approved = '0' AND comment_type IN ('','comment')" );
		$out[] = GuardNgin_Comments::old(); // lane less-notices
		if ( $wait ) {
			$out[] = $t::item( 'settings-waiting-comments', 'ask', 'Comments waiting for approval: ' . $wait, 'Usually spam. Look at them before you delete anything.' ) + GuardNgin_Edit_Links::at( 'edit-comments.php?comment_status=moderated', 'Open these comments' );
		}
		return $out;
	}

	/**
	 * Does a page tell search engines to stay away? In whatever order its tag says it.
	 *
	 * @param string $html Page.
	 * @return bool
	 */
	public static function says_no( $html ) {
		preg_match_all( '~<meta\s[^>]*robots[^>]*>~i', (string) $html, $all );
		foreach ( $all[0] as $tag ) {
			if ( 'robots' === strtolower( (string) GuardNgin_Attribute::get( $tag, 'name' ) ) && false !== stripos( (string) GuardNgin_Attribute::get( $tag, 'content' ), 'noindex' ) ) {
				return true;
			}
		}
		return false;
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
		if ( ! $allowed ) {
			if ( function_exists( 'wp_get_environment_type' ) && 'production' !== wp_get_environment_type() ) {
				return $t::item( 'settings-search', 'info', 'Hidden from Google, as a test website should be', 'WP_ENVIRONMENT_TYPE says that this is no real website.' );
			}
			return $t::item( 'settings-search', 'fix', 'This site is hidden from Google', 'Settings > Reading: "Discourage search engines" is ticked. That is right while a website is built. Press the button when it is ready for visitors.', 'search-on' );
		}
		return $t::item( 'settings-search', $no ? 'ask' : 'ok', $no ? 'This site is hidden from Google' : 'Google may show this site', $no ? 'The home page says noindex. Look in the SEO plugin.' : '' );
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
	 * Somebody typed in a new administration email, and nobody has clicked the link in the email about it. WordPress writes to the
	 * old address until then, for years if need be, and that mailbox can be gone.
	 *
	 * @return array|null Item. Null = none is waiting.
	 */
	private static function waiting() {
		$t   = 'GuardNgin_Tools';
		$new = (string) get_option( 'new_admin_email' );
		if ( '' === $new || get_option( 'admin_email' ) === $new ) {
			get_option( self::WAITING ) && ! GuardNgin_Site::readonly() ? delete_option( self::WAITING ) : null;
			return null;
		}
		// WordPress makes a new link each time the address is typed in: then the days start again.
		$link = get_option( 'adminhash' );
		$is   = substr( wp_hash( $new . '|' . ( isset( $link['hash'] ) && is_string( $link['hash'] ) ? $link['hash'] : '' ) ), 0, 16 );
		$seen = get_option( self::WAITING );
		if ( ! isset( $seen['is'], $seen['since'] ) || $seen['is'] !== $is || $seen['since'] > time() ) {
			$seen = array( 'is' => $is, 'since' => time() );
			GuardNgin_Site::readonly() || update_option( self::WAITING, $seen, false );
		}
		$long = time() - $seen['since'];
		$who  = 'Whoever reads the emails of ' . GuardNgin_Maillog::mask( $new ) . ' has the email of WordPress with the link. It works for everybody who can log in as an administrator, so that person can also send you the link.';
		if ( $long < self::PATIENCE ) {
			return $t::item( 'settings-admin-email-waiting', 'ask', 'A new administration email waits for confirmation', $who . ' Until then the old address stays.' );
		}
		return $t::item( 'settings-admin-email-waiting', 'ask', 'Nobody has confirmed the new administration email for ' . (int) floor( $long / DAY_IN_SECONDS ) . ' days', $who . ' Until then WordPress writes to the old address, and perhaps nobody reads that any more. When the email is gone, type the new address in again under Settings > General: WordPress sends a new one.' ) + array( 'who' => 'you' );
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
				return $t::item( 'settings-admin-email', 'ask', 'The administration email has the domain of this website, and the address for the form tests too', 'Make sure that it is your address, not the one of the company that looks after your website. Settings > General.' );
			}
			return $t::item( 'settings-admin-email', 'ask', 'The administration email has the same domain as the address for the form tests', 'It should be your address, not the one of the company that looks after your website. Settings > General.' );
		}
		return $t::item( 'settings-admin-email', $own ? 'ok' : 'info', $own ? 'The administration email belongs to the domain' : 'The administration email uses another domain (' . $part . ')', $own ? '' : 'Make sure that it is your address.' );
	}
}
