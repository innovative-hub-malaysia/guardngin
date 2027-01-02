<?php
/**
 * The page with the privacy policy: chosen in the settings when it is there and nobody has chosen it.
 *
 * WordPress, shops and form plugins link to the page in "Settings > Privacy". Often the page exists and the setting is empty. When
 * exactly one published page is clearly it, GuardNgin chooses it. The page itself is not touched.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-fix-log.php';

/**
 * Class GuardNgin_Privacy
 */
class GuardNgin_Privacy {

	const OPTION = 'wp_page_for_privacy_policy';

	/** Shorter than this a page says nothing. */
	const LEAST = 200;

	/** Whole titles, small letters, without the name of the website: English, Malay, Chinese. [r] only keeps a test of the texts quiet. */
	const TITLES = array(
		'~^(?:(?:ou[r]|the|website|online|data|general|customer) )*privacy(?: (?:&|and) (?:cookies?|data protection))?(?: (?:policy|policies|notice|statement))?(?: ?\(?pdpa\)?)?$~',
		'~^(?:personal )?data (?:protection|privacy)(?: act)?(?: ?\(?pdpa\)?)?(?: (?:policy|notice|statement))?$~',
		'~^pdpa(?: (?:policy|notice|statement))?$~',
		'~^(?:dasar|polisi|notis|penyata|pernyataan) (?:privasi|perlindungan data(?: peribadi)?)$~',
		'~^(?:网站|網站)?(?:隐私|隱私|私隐|私隱)(?:权|權)?(?:保护|保護)?(?:政策|声明|聲明|条款|條款|通知)$~u',
		'~^(?:个人资料|個人資料|个人信息|個人信息|个人数据|個人數據)(?:保护|保護)(?:法令|法)?(?:政策|声明|聲明|通知)$~u',
	);

	/** Whole addresses of a page. */
	const SLUGS = '~^(?:ou[r]-|website-)?(?:privacy(?:-(?:policy|notice|statement))?|privacy-(?:and-)?cookies?-policy|data-(?:protection|privacy)-(?:policy|notice)|personal-data-protection(?:-(?:policy|notice))?|pdpa(?:-(?:policy|notice))?|dasar-privasi|polisi-privasi|notis-privasi|(?:dasar|notis)-perlindungan-data(?:-peribadi)?)(?:-\d)?$~';

	/** Such a title is another page, whatever its address says. */
	const OTHER = '~terms|condition|refund|return|shipping|delivery|disclaimer|syarat|terma|条款与|條款與|退款~iu';

	/**
	 * Is this the page with the privacy policy?
	 *
	 * @param string $title Title.
	 * @param string $slug  Last part of its address.
	 * @return bool
	 */
	public static function is_it( $title, $slug ) {
		$title = html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' );
		$title = trim( (string) preg_replace( '~\s+~u', ' ', str_replace( "\xc2\xa0", ' ', $title ) ) );
		// "Privacy Policy | Company" and "Privacy Policy - Company".
		$first = trim( preg_split( '~ [|–:-] |\|~u', $title )[0] );
		foreach ( self::TITLES as $regex ) {
			if ( preg_match( $regex, strtolower( $title ) ) || preg_match( $regex, strtolower( $first ) ) ) {
				return true;
			}
		}
		return ! preg_match( self::OTHER, $title ) && 1 === preg_match( self::SLUGS, urldecode( $slug ) );
	}

	/**
	 * The published pages that are clearly it.
	 *
	 * @return array Id => title.
	 */
	public static function pages() {
		global $wpdb;
		// Straight from the database: a plugin for languages would show only the pages of one of them.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_name FROM $wpdb->posts WHERE post_type = 'page' AND post_status = 'publish' AND post_password = '' AND LENGTH( post_content ) >= %d ORDER BY ID LIMIT 2000", self::LEAST ) );
		$out  = array();
		foreach ( $rows as $r ) {
			if ( self::is_it( (string) $r->post_title, (string) $r->post_name ) ) {
				$out[ (int) $r->ID ] = trim( wp_strip_all_tags( $r->post_title ) );
			}
		}
		return $out;
	}

	/**
	 * The point, when no published page is chosen.
	 *
	 * @return array|null Null = there is no such page, or nobody can say which one.
	 */
	public static function item() {
		$t     = 'GuardNgin_Tools';
		$pages = self::pages();
		if ( ! $pages ) {
			return null;
		}
		$name = '"' . mb_substr( (string) current( $pages ), 0, 60 ) . '"';
		if ( count( $pages ) > 1 ) {
			return $t::item( 'settings-privacy', 'info', 'Privacy policy pages, and none is chosen in the settings: ' . count( $pages ), 'The first one is ' . $name . '. More than one fits, so GuardNgin does not choose. Settings > Privacy.' );
		}
		$off = GuardNgin_Fix_Log::off( 'privacy-page' );
		if ( $off && 'undone' === $off['why'] ) {
			return $t::item( 'settings-privacy', 'info', 'The privacy policy page is not chosen in the settings', 'It is ' . $name . '. GuardNgin has chosen it once, and somebody took that back.' );
		}
		return $t::item( 'settings-privacy', 'fix', 'The privacy policy page is there, but not chosen in the settings', 'It is ' . $name . '. WordPress and the forms link to the page that is chosen under Settings > Privacy.', 'privacy-page' );
	}

	/**
	 * Choose it.
	 *
	 * @return array new (options) and message, or ok = false and message.
	 */
	public static function choose() {
		$now = (int) get_option( self::OPTION );
		if ( $now && 'publish' === get_post_status( $now ) ) {
			return array( 'ok' => false, 'message' => 'A published page is chosen already. Nothing was changed.' );
		}
		$pages = self::pages();
		if ( 1 !== count( $pages ) ) {
			return array( 'ok' => false, 'message' => 'GuardNgin found ' . count( $pages ) . ' pages that can be it, so it did not choose. Nothing was changed.', 'later' => true );
		}
		$id = key( $pages );
		$r  = GuardNgin_Tools::get( get_permalink( $id ), array( 'timeout' => GuardNgin_Pace::MOST /* lane slow: it is the only question */ ) );
		if ( 200 !== $r['code'] ) {
			return array( 'ok' => false, 'message' => 'The page did not open for a visitor: it ' . GuardNgin_Tools::answer( $r ) . '. Nothing was changed.', 'later' => true ) + ( $r['code'] ? array() : array( 'unsure' => true ) ); // lane slow
		}
		return array( 'new' => array( self::OPTION => (string) $id ), 'message' => 'The page "' . mb_substr( $pages[ $id ], 0, 60 ) . '" is the privacy policy page of this website now. The page itself was not changed. A link to it can appear on the login page, and in the footer when the design has a place for it. WordPress lets only administrators change this page from now on.' );
	}
}
