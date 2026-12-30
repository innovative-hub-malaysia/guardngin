<?php
/**
 * Updates from the GitHub releases, through the normal WordPress update flow.
 *
 * Off per site: the setting, or GUARDNGIN_DISABLE_AUTO_UPDATE in wp-config.php (wins).
 *
 * Every release is signed. The key for signing is not on GitHub, so a stolen GitHub login is not enough to bring code
 * to the websites. The signature is for one zip and one version number.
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

	/**
	 * Public key of the releases (Ed25519, base64). Made by bin/make-key.php. Empty = no updates at all.
	 */
	const PUBLIC_KEY = 'MKZAOxkaoIEmvlnHNmPo6AXb8LH+hJkvQHo0mKKNn7w=';

	/** Only the zip made by bin/build-release.sh, whatever else hangs on a release. */
	const ASSET = '/^guardngin-[\d.]+\.zip$/';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'download' ), PHP_INT_MAX, 4 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'auto_update' ), 10, 2 );
		if ( '' === static::PUBLIC_KEY ) {
			return;
		}
		require_once GUARDNGIN_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';
		$checker = PucFactory::buildUpdateChecker( self::REPO_URL, GUARDNGIN_FILE, 'guardngin' );
		// The zip attached to the release, never GitHub's source archive (wrong folder name).
		$api = $checker->getVcsApi();
		$api->enableReleaseAssets( self::ASSET, $api::REQUIRE_RELEASE_ASSETS );
	}

	/**
	 * Download an update of this plugin and look at its signature, before WordPress unpacks it. Used for the automatic
	 * update, for a click, and for WP-CLI.
	 *
	 * @param bool|string|WP_Error $reply    Answer of another plugin: a file it has downloaded already.
	 * @param string               $package  Address of the zip.
	 * @param object               $upgrader Not used.
	 * @param array                $extra    What is updated.
	 * @return bool|string|WP_Error File, or the reason to stop.
	 */
	public static function download( $reply, $package, $upgrader = null, $extra = array() ) {
		if ( ! is_array( $extra ) || ! isset( $extra['plugin'] ) || GUARDNGIN_BASENAME !== $extra['plugin'] || is_wp_error( $reply ) ) {
			return $reply;
		}
		$offers  = get_site_transient( 'update_plugins' );
		$version = isset( $offers->response[ GUARDNGIN_BASENAME ]->new_version ) ? (string) $offers->response[ GUARDNGIN_BASENAME ]->new_version : '';
		if ( ! version_compare( $version, GUARDNGIN_VERSION, '>' ) ) {
			return self::refused( 'the offered version is not newer' );
		}
		$answer = wp_safe_remote_get( $package . '.sig', array( 'timeout' => 15, 'limit_response_size' => 1024 ) );
		if ( is_wp_error( $answer ) || 200 !== (int) wp_remote_retrieve_response_code( $answer ) ) {
			return self::refused( 'its signature is missing' );
		}
		$file = is_string( $reply ) && '' !== $reply ? $reply : download_url( $package, 300 );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( ! static::signed( $file, $version, wp_remote_retrieve_body( $answer ) ) ) {
			wp_delete_file( $file );
			return self::refused( 'its signature is wrong' );
		}
		return $file;
	}

	/**
	 * Reason for WordPress to stop.
	 *
	 * @param string $why Reason.
	 * @return WP_Error
	 */
	private static function refused( $why ) {
		return new WP_Error( 'guardngin_signature', 'GuardNgin was not updated: ' . $why . '. Nothing changed on this website.' );
	}

	/**
	 * What is signed: the version and the fingerprint of the zip. With the version in it, an old zip cannot come back
	 * as a new one.
	 *
	 * @param string $file    Zip.
	 * @param string $version Version.
	 * @return string
	 */
	public static function message( $file, $version ) {
		return "guardngin release\n" . $version . "\n" . hash_file( 'sha256', $file );
	}

	/**
	 * Is this the zip of this version, signed with our key?
	 *
	 * @param string $file      Zip.
	 * @param string $version   Version.
	 * @param string $signature Signature, base64.
	 * @return bool
	 */
	public static function signed( $file, $version, $signature ) {
		$key       = base64_decode( static::PUBLIC_KEY, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$signature = base64_decode( trim( (string) $signature ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( ! is_file( $file ) || ! is_string( $key ) || 32 !== strlen( $key ) || ! is_string( $signature ) || 64 !== strlen( $signature ) ) {
			return false;
		}
		try {
			// WordPress brings this function when PHP does not have it.
			return true === sodium_crypto_sign_verify_detached( $signature, self::message( $file, $version ), $key );
		} catch ( Throwable $e ) {
			return false;
		}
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
		if ( '' === static::PUBLIC_KEY ) {
			return false;
		}
		if ( defined( 'GUARDNGIN_DISABLE_AUTO_UPDATE' ) ) {
			return ! GUARDNGIN_DISABLE_AUTO_UPDATE;
		}
		return (bool) GuardNgin_Settings::get( 'auto_update' );
	}
}
