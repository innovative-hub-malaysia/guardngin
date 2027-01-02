<?php
/**
 * The spam check of Google (reCAPTCHA) that no form uses. Divi loads it on every page with a form as soon as a key is saved, also when
 * all forms have the sum of Divi. Nothing is changed in Divi, and the key stays.
 *
 * Two things keep a form safe that uses it: GuardNgin turns this on only when it finds no such form in the pages, the Theme Builder, the
 * library, the widgets and the presets. And on every page that is made, a form that uses it says so itself: then the script stays.
 *
 * Scripts of other plugins stay, Contact Form 7 has its own.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Output_Robot
 */
class GuardNgin_Output_Robot {

	/** Divi's script, which loads the one of Google. */
	const SCRIPT = 'et-core-api-spam-recaptcha';

	/** Divi writes this at a form that uses it, and its script looks for it. */
	const FORM = 'et_pb_recaptcha_enabled';

	/** Option of Divi with the keys. */
	const KEYS = 'et_core_api_spam_options';

	/** Options that can hold a form, or a setting for all forms: widgets, presets and settings of Divi. */
	const OPTIONS = '~^(?:widget_|et_)~';

	/** So many texts in one question. */
	const ROWS = 50;

	/** Has a form of this page asked for it? @var bool */
	private static $wanted = false;

	/**
	 * Hooks, only when it is on.
	 */
	public static function init() {
		foreach ( array( 'do_shortcode_tag', 'render_block' ) as $hook ) {
			add_filter( $hook, GuardNgin_Quiet::hook( array( __CLASS__, 'look' ) ), PHP_INT_MAX );
		}
		add_action( 'wp_print_footer_scripts', GuardNgin_Quiet::hook( array( __CLASS__, 'leave_out' ) ), 0, 0 );
		// Somebody turns it on in a form: everything is as before at once, also in saved pages.
		add_action( 'wp_after_insert_post', GuardNgin_Quiet::hook( array( __CLASS__, 'saved' ) ), 10, 2 );
		foreach ( array( 'added_option', 'update_option' ) as $hook ) {
			add_action( $hook, GuardNgin_Quiet::hook( array( __CLASS__, 'option' ) ), 10, 3 );
		}
	}

	/**
	 * A part of the page is ready.
	 *
	 * @param string $html Its HTML.
	 * @return string
	 */
	public static function look( $html ) {
		self::$wanted = self::$wanted || ( is_string( $html ) && false !== strpos( $html, self::FORM ) );
		return $html;
	}

	/** All forms of this page are made, and the scripts come now. The script stays known, for others that need it. */
	public static function leave_out() {
		self::$wanted || wp_dequeue_script( self::SCRIPT );
	}

	/**
	 * A page, a layout or something of the library was saved.
	 *
	 * @param int     $id   Number.
	 * @param WP_Post $post It.
	 */
	public static function saved( $id, $post ) {
		if ( is_object( $post ) && 'revision' !== $post->post_type && ! in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) && self::asks( $post->post_content ) ) {
			self::back();
		}
	}

	/**
	 * An option was saved.
	 *
	 * @param string $name Option.
	 * @param mixed  $old  Value, or the one before.
	 * @param mixed  $new  Value now. A new option has none here.
	 */
	public static function option( $name, $old, $new = null ) {
		$value = null === $new ? $old : $new;
		if ( preg_match( self::OPTIONS, $name ) && self::KEYS !== $name && self::asks( is_string( $value ) ? $value : serialize( $value ) ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- only to search in it.
			self::back();
		}
	}

	/** Divi loads it again. The saved pages go, see GuardNgin_Output::init(). */
	public static function back() {
		self::$wanted = true;
		if ( GuardNgin_Output::may_save() && delete_option( GuardNgin_Output::SWITCHES['robot'] ) ) {
			GuardNgin_Events::add( 'fix', 'robot-off', 'info', 'Pages with a form load the spam check of Google again', array( 'ok' => true, 'by' => 'automatic', 'message' => 'A form of this website uses it now, or it is not clear if one does.' ) );
		}
	}

	/**
	 * Does a form in this text use it? What is not clear counts as yes.
	 *
	 * @param mixed $text Text with shortcodes, blocks, or settings of any kind.
	 * @return bool
	 */
	public static function asks( $text ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return false;
		}
		// Blocks of Divi 5 have other words for it.
		if ( preg_match( '~divi/(?:contact-form|signup)\b~', $text ) && preg_match( '~spam|recaptcha~i', str_replace( 'use_spam_service', '', $text ) ) ) {
			return true;
		}
		// "off" behind it in any way to write it: as a shortcode, in a block, in JSON, or as PHP saves it.
		return substr_count( $text, 'use_spam_service' ) > preg_match_all( '~use_spam_service(?:&[\w\#]+;|\bs:\d+:|u00[0-9a-f]{2}|[\\\\"\'=:;,\s\x{2018}-\x{201F}\x{2032}\x{2033}])*+off\b~u', $text );
	}

	/**
	 * Is a key saved in Divi?
	 *
	 * @return bool
	 */
	public static function has_key() {
		$has = false;
		$all = (array) get_option( self::KEYS, array() );
		array_walk_recursive(
			$all,
			static function ( $value, $name ) use ( &$has ) {
				$has = $has || ( 'site_key' === $name && is_string( $value ) && '' !== trim( $value ) );
			}
		);
		return $has;
	}

	/**
	 * Look for a form that uses it, and for pages with a form.
	 *
	 * @return array|false|null forms: addresses of two pages. False = a form uses it, or it is not clear. Null = the database did not answer.
	 */
	public static function free() {
		global $wpdb;
		$last = 0;
		do {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB -- only a look, nothing may be remembered.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE ID > %d AND post_type <> 'revision' AND post_status NOT IN ('trash','auto-draft') AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID LIMIT %d", $last, '%use\_spam\_service%', '%divi/contact-form%', '%divi/signup%', self::ROWS ), ARRAY_A );
			if ( ! is_array( $rows ) || $wpdb->last_error ) {
				return null;
			}
			foreach ( $rows as $row ) {
				if ( self::asks( $row['post_content'] ) ) {
					return false;
				}
				$last = (int) $row['ID'];
			}
			if ( $rows && ! GuardNgin_Job::more( GuardNgin_Job::HARD - 6 ) ) {
				return null; // Very many: nobody waits for that.
			}
		} while ( count( $rows ) === self::ROWS );
		// phpcs:ignore WordPress.DB -- only a look, nothing may be remembered.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND ( option_value LIKE %s OR option_value LIKE %s )", 'widget\_%', 'et\_%', '%use\_spam\_service%', '%divi/%' ), ARRAY_A );
		if ( ! is_array( $rows ) || $wpdb->last_error ) {
			return null;
		}
		foreach ( $rows as $row ) {
			if ( self::asks( $row['option_value'] ) ) {
				return false;
			}
		}
		// phpcs:ignore WordPress.DB -- only a look, nothing may be remembered.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_password = '' AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID LIMIT 2", '%[et\_pb\_contact\_form%', '%[et\_pb\_signup%', '%divi/contact-form%' ) );
		return array( 'forms' => array_values( array_filter( array_map( 'get_permalink', (array) $ids ) ) ) );
	}

	/**
	 * Does this page load it, and no form of it uses it?
	 *
	 * @param string $html Page.
	 * @return bool
	 */
	public static function is_idle( $html ) {
		return preg_match( '~<script\b[^>]*\sid\s*=\s*["\']?\s*' . self::SCRIPT . '-js(?![\w-])~i', $html ) && false === strpos( preg_replace( '~<style\b[^>]*>.*?</style\s*>|<script\b[^>]*>.*?</script\s*>~is', '', $html ), self::FORM );
	}
}
