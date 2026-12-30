<?php
/**
 * Updates from the GitHub releases, through the normal WordPress update flow.
 *
 * Off per site: the setting, or GUARDNGIN_DISABLE_AUTO_UPDATE in wp-config.php (wins).
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

/**
 * Class GuardNgin_Updates
 */
class GuardNgin_Updates {

	const REPO_URL = 'https://github.com/innovative-hub-malaysia/guardngin/';

	/** Only the zip made by bin/build-release.sh, whatever else hangs on a release. */
	const ASSET = '/^guardngin-[\d.]+\.zip$/';

	/**
	 * Hooks.
	 */
	public static function init() {
		require_once GUARDNGIN_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';
		$checker = PucFactory::buildUpdateChecker( self::REPO_URL, GUARDNGIN_FILE, 'guardngin' );
		// The zip attached to the release, never GitHub's source archive (wrong folder name).
		$api = $checker->getVcsApi();
		$api->enableReleaseAssets( self::ASSET, $api::REQUIRE_RELEASE_ASSETS );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'auto_update' ), 10, 2 );
	}

	/**
	 * Update this plugin by itself, unless the site opted out.
	 *
	 * @param bool|null $update Default answer.
	 * @param object    $item   The offer.
	 * @return bool|null
	 */
	public static function auto_update( $update, $item ) {
		if ( ! is_object( $item ) || ! isset( $item->plugin ) || GUARDNGIN_BASENAME !== $item->plugin ) {
			return $update;
		}
		if ( defined( 'GUARDNGIN_DISABLE_AUTO_UPDATE' ) ) {
			return ! GUARDNGIN_DISABLE_AUTO_UPDATE;
		}
		return (bool) GuardNgin_Settings::get( 'auto_update' );
	}
}
