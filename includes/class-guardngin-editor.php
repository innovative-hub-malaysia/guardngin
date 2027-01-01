<?php
/**
 * The editor for the files of plugins and designs inside wp-admin: GuardNgin switches it off when nobody has decided about it.
 *
 * WordPress asks the constant DISALLOW_FILE_EDIT, and then the rights. GuardNgin leaves the constant alone, because another plugin can set it
 * late, and PHP writes a warning when it is there twice. So it refuses the three rights, as long as nobody has set the constant: what
 * wp-config.php, another plugin or the design says counts. No file is changed. When GuardNgin is off, the editor is as it was before.
 *
 * Loaded on every request, so it is kept small.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Editor
 */
class GuardNgin_Editor {

	const FIX = 'editor-off';

	/** Option: 1 = GuardNgin keeps it closed. For a network it is one for all websites: its files are the same. */
	const OPTION = 'guardngin_no_editor';

	/** Transient: the key of the test, see asked(). */
	const KEY = 'guardngin_editor_key';

	/** The rights of this editor. */
	const RIGHTS = array( 'edit_files', 'edit_plugins', 'edit_themes' );

	/** Hooks. */
	public static function init() {
		add_filter( 'map_meta_cap', GuardNgin_Quiet::hook( array( __CLASS__, 'refuse' ) ), PHP_INT_MAX, 2 );
		// After all plugins and the design, and before wp-admin and admin-ajax.php ask for a right.
		add_action( 'wp_loaded', GuardNgin_Quiet::hook( array( __CLASS__, 'look' ) ), PHP_INT_MAX );
	}

	/**
	 * What somebody needs for one of these rights: nobody has it.
	 *
	 * @param string[] $needs What WordPress says.
	 * @param string   $right Right.
	 * @return string[]
	 */
	public static function refuse( $needs, $right ) {
		return in_array( $right, self::RIGHTS, true ) && 'guardngin' === self::state() ? array( 'do_not_allow' ) : $needs;
	}

	/** The test of the fix asks. */
	public static function look() {
		isset( $_GET['guardngin-editor'] ) && self::asked(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- one-time key instead.
	}

	/**
	 * Is the switch on?
	 *
	 * @return bool
	 */
	public static function is_on() {
		return '1' === (string) ( is_multisite() ? get_site_option( self::OPTION, '' ) : get_option( self::OPTION, '' ) );
	}

	/**
	 * Who has decided about the editor?
	 *
	 * @return string closed or open = the website itself says so, guardngin = GuardNgin closes it, empty = nobody, so it is open.
	 */
	public static function state() {
		if ( defined( 'DISALLOW_FILE_EDIT' ) ) {
			return DISALLOW_FILE_EDIT ? 'closed' : 'open';
		}
		return self::is_on() ? 'guardngin' : '';
	}

	/**
	 * For the watch over changes. The other websites of a network do not count what the main one switches.
	 *
	 * @return bool
	 */
	public static function is_closed() {
		$state = self::state();
		return 'closed' === $state || ( 'guardngin' === $state && ( ! is_multisite() || is_main_site() ) );
	}

	/** The test of the fix asks a new request: is it closed there? Only with its key, and the answer is one word. */
	private static function asked() {
		$want = get_transient( self::KEY );
		$key  = sanitize_text_field( wp_unslash( $_GET['guardngin-editor'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
		if ( $want && is_string( $key ) && hash_equals( (string) $want, hash( 'sha256', $key ) ) && ! headers_sent() ) {
			// In a network nobody without a login has this right, so that alone proves nothing.
			header( 'X-GuardNgin-Editor: ' . ( '' !== self::state() && in_array( 'do_not_allow', map_meta_cap( 'edit_plugins', 0 ), true ) ? 'off' : 'on' ) );
		}
	}
}
