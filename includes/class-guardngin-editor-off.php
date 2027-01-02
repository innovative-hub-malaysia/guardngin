<?php
/**
 * The point about the editor for files in wp-admin, and the repair: turned on, tested in a new request, and taken back when something is not
 * right. What every request needs for it is in GuardNgin_Editor.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-fix-log.php';

/**
 * Class GuardNgin_Editor_Off
 */
class GuardNgin_Editor_Off {

	/**
	 * The point.
	 *
	 * @return array Item.
	 */
	public static function item() {
		$t     = 'GuardNgin_Tools';
		$state = GuardNgin_Editor::state();
		if ( in_array( $state, array( 'closed', 'guardngin' ), true ) || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) ) {
			return $t::item( 'security-file-edit', 'ok', 'File editing in wp-admin is off', 'guardngin' === $state ? 'GuardNgin keeps it off. wp-config.php was not changed.' : '' );
		}
		if ( 'open' === $state ) {
			return $t::item( 'security-file-edit', 'ask', 'Files can be edited in wp-admin, because wp-config.php says so', 'DISALLOW_FILE_EDIT is false there, or in the code of a plugin or design. Somebody decided this, so GuardNgin does not change it. Set it to true, or take the line out: then GuardNgin turns the editor off.' );
		}
		if ( is_multisite() && ! is_main_site() ) {
			return $t::item( 'security-file-edit', 'ask', 'Files can be edited in wp-admin', 'The main website of this network turns it off for all of them, when GuardNgin is on there.' );
		}
		$off = GuardNgin_Fix_Log::off( GuardNgin_Editor::FIX );
		if ( $off && 'undone' === $off['why'] ) {
			return $t::item( 'security-file-edit', 'info', 'Files can be edited in wp-admin, as somebody wanted', 'GuardNgin had turned it off, and somebody took that back.' );
		}
		return $t::item( 'security-file-edit', 'fix', 'Files can be edited in wp-admin', 'Who steals one login can put bad code into plugins and designs there. Updates do not need this editor. GuardNgin turns it off without a change in wp-config.php. It does this by itself in the next night.', GuardNgin_Editor::FIX );
	}

	/**
	 * Turn it off, and look at the website before and after.
	 *
	 * @return array For GuardNgin_Fixes.
	 */
	public static function off() {
		$no = static function ( $message ) {
			return array( 'ok' => false, 'message' => $message . ' Nothing was changed.', 'later' => true );
		};
		if ( is_multisite() && ! is_main_site() ) {
			return $no( 'The main website of this network does this for all of them.' );
		}
		$state = GuardNgin_Editor::state();
		if ( '' !== $state ) {
			return $no( 'open' === $state ? 'DISALLOW_FILE_EDIT is set to false in wp-config.php, or in the code of a plugin or design. Somebody decided that.' : 'The editor is off.' );
		}
		$r = self::home();
		if ( 200 !== $r['code'] ) {
			return $no( 'The website ' . GuardNgin_Tools::answer( $r ) . ' before the change.' ) + ( $r['code'] ? array() : array( 'unsure' => true ) );
		}
		if ( ! GuardNgin_Fixes::note( array(), array( 'editor' => 1 ) ) ) {
			return $no( 'The database did not keep the note for Undo.' );
		}
		self::save( true );
		return self::proven( strlen( $r['body'] ) );
	}

	/**
	 * Is it closed in a new request, and does the website open? No = the switch goes back.
	 *
	 * @param int $size Length of the home page before. 0 = not known.
	 * @return array For GuardNgin_Fixes.
	 */
	private static function proven( $size = 0 ) {
		$why = '';
		$r   = self::home();
		if ( 200 !== $r['code'] ) {
			$why = 'The website ' . GuardNgin_Tools::answer( $r ) . ' after the change.';
		} elseif ( strlen( $r['body'] ) < 0.9 * $size ) {
			$why = 'The home page was not complete after the change.';
		}
		$is = '';
		if ( ! $why ) {
			$key = wp_generate_password( 40, false );
			set_transient( GuardNgin_Editor::KEY, hash( 'sha256', $key ), MINUTE_IN_SECONDS );
			// Never from a page cache. What this address answers does not matter, only the line that close() adds.
			$r = GuardNgin_Tools::get( add_query_arg( 'guardngin-editor', $key, admin_url( 'admin-ajax.php' ) ), array( 'redirection' => 0 ) );
			delete_transient( GuardNgin_Editor::KEY );
			$is  = isset( $r['headers']['x-guardngin-editor'] ) ? (string) current( (array) $r['headers']['x-guardngin-editor'] ) : '';
			$why = 'off' === $is ? '' : ( 'on' === $is ? 'The editor was still on after the change.' : 'GuardNgin could not see in a new request if the editor is off.' );
		}
		if ( $why ) {
			self::save( false );
			return array( 'ok' => false, 'message' => $why . ' Everything is as before.', 'later' => true ) + ( $r['code'] ? array() : array( 'unsure' => true ) );
		}
		return array( 'ok' => true, 'message' => 'Nobody can change the files of plugins and designs inside WordPress any more. Updates work as before. wp-config.php was not changed.', 'old' => array(), 'new' => array( 'editor' => 1 ) );
	}

	/**
	 * PHP was stopped after the change: test it now, or take it back.
	 *
	 * @param array $old  Nothing.
	 * @param array $new  Nothing that is needed.
	 * @param bool  $back No test any more, only back.
	 * @return array For GuardNgin_Fixes.
	 */
	public static function finish( $old, $new, $back ) {
		if ( $back ) {
			self::save( false );
			return array( 'ok' => false, 'message' => 'The test stopped every time, so everything is as before.', 'later' => true );
		}
		// PHP can have been stopped between the note and the switch.
		GuardNgin_Editor::is_on() || self::save( true );
		return self::proven();
	}

	/**
	 * Undo.
	 *
	 * @return array ok, message.
	 */
	public static function undo() {
		self::save( false );
		if ( GuardNgin_Editor::is_on() ) {
			return array( 'ok' => false, 'message' => 'WordPress did not save this. Nothing was put back.' );
		}
		return array( 'ok' => true, 'message' => 'closed' === GuardNgin_Editor::state() ? 'GuardNgin does not turn the editor off any more. It stays off, because wp-config.php or a plugin says so.' : 'Files can be edited in wp-admin again.' );
	}

	/**
	 * Save the switch, and tell the watch that GuardNgin did it.
	 *
	 * @param bool $on New value.
	 */
	private static function save( $on ) {
		if ( is_multisite() ) {
			$on ? update_site_option( GuardNgin_Editor::OPTION, '1' ) : delete_site_option( GuardNgin_Editor::OPTION );
		} else {
			$on ? update_option( GuardNgin_Editor::OPTION, '1', true ) : delete_option( GuardNgin_Editor::OPTION );
		}
		// In the request that updates GuardNgin this can still be the class of the version before.
		class_exists( 'GuardNgin_Watch', false ) && is_callable( array( 'GuardNgin_Watch', 'editor_is' ) ) && GuardNgin_Watch::editor_is( GuardNgin_Editor::is_closed() );
	}

	/**
	 * The home page as a visitor gets it, never from a page cache.
	 *
	 * @return array See GuardNgin_Tools::get().
	 */
	private static function home() {
		return GuardNgin_Tools::get( add_query_arg( 'guardngin-look', wp_generate_password( 8, false ), home_url( '/' ) ) );
	}
}
