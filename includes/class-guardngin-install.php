<?php
/**
 * The door for files of a plugin or a theme that come from a zip: a new plugin, and a new version of one that is there. WordPress does the work.
 *
 * Who calls it has proven before that the zip is the right one, and has written down what it does, so that another request can put it back when
 * PHP is killed here. Afterwards the caller looks at the website.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-sight.php';
require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Install
 */
class GuardNgin_Install {

	/**
	 * What is in the zip.
	 *
	 * @param string $zip    File.
	 * @param string $folder The only folder that may be in it.
	 * @return array Name in this folder => size. Empty = it cannot be read, or something is outside this folder.
	 */
	public static function listed( $zip, $folder ) {
		$all = array();
		if ( class_exists( 'ZipArchive' ) ) {
			$z = new ZipArchive();
			if ( true !== $z->open( $zip ) ) {
				return array();
			}
			for ( $i = 0; $i < $z->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
				$one                 = $z->statIndex( $i );
				$all[ $one['name'] ] = (int) $one['size'];
			}
			$z->close();
		} else {
			// As WordPress does it on a server without that.
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
			$z = new PclZip( $zip );
			foreach ( (array) $z->listContent() as $one ) {
				if ( is_array( $one ) ) {
					$all[ $one['filename'] ] = (int) $one['size'];
				}
			}
		}
		$out = array();
		foreach ( $all as $name => $size ) {
			if ( 0 !== strpos( $name, $folder . '/' ) || false !== strpos( $name, '..' ) ) {
				return array();
			}
			if ( '/' !== substr( $name, -1 ) ) {
				$out[ substr( $name, strlen( $folder ) + 1 ) ] = $size;
			}
		}
		return $out;
	}

	/**
	 * Install a plugin, and look whether every file of the zip has arrived. The zip goes in any case.
	 *
	 * @param string $zip    File.
	 * @param string $folder Folder of the plugin.
	 * @param array  $files  See listed().
	 * @param bool   $over   May it take the place of a folder that is there? The caller has looked whose folder that is.
	 * @return bool|string True = all is there. Text = why not, empty when WordPress gives no reason.
	 */
	public static function add( $zip, $folder, $files, $over ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$skin      = new Automatic_Upgrader_Skin();
		$installer = new Plugin_Upgrader( $skin );
		try {
			$r = $installer->install( $zip, array( 'overwrite_package' => $over ) );
		} finally {
			wp_delete_file( $zip );
		}
		if ( true === $r && self::is_there( WP_PLUGIN_DIR . '/' . $folder, $files ) ) {
			return true;
		}
		// WordPress often gives back nothing, and leaves the reason in its skin.
		$r = is_wp_error( $r ) || empty( $skin->result ) ? $r : $skin->result;
		return is_wp_error( $r ) ? rtrim( GuardNgin_Text::short( wp_strip_all_tags( $r->get_error_message() ) ), '. ' ) : '';
	}

	/**
	 * Are all these files there, as large as in the zip? On a full disk one of them is missing or cut off.
	 *
	 * @param string $dir   Path.
	 * @param array  $files See listed().
	 * @return bool
	 */
	private static function is_there( $dir, $files ) {
		clearstatcache();
		foreach ( $files as $name => $size ) {
			if ( false !== GuardNgin_Sight::ask( 'is_link', "$dir/$name" ) || ! GuardNgin_Sight::is_file( "$dir/$name" ) || GuardNgin_Sight::ask( 'filesize', "$dir/$name" ) !== $size ) {
				return false;
			}
		}
		return (bool) $files;
	}

	/**
	 * Put a new version in the place of the old one.
	 *
	 * @param string   $kind plugin or theme.
	 * @param string   $name Its name for WordPress: folder/file.php, or the folder of the theme.
	 * @param string   $zip  File. It stays.
	 * @param callable $last Gets the unpacked folder, right before WordPress puts it in the place of the old one. Here the caller looks at it, and
	 *                       moves the old folder away. Gives the folder back, or a WP_Error: then nothing was changed by WordPress.
	 * @return string Empty = WordPress says that it worked, otherwise the reason.
	 */
	public static function update( $kind, $name, $zip, $last ) {
		$is      = static function ( $extra ) use ( $kind, $name ) {
			return isset( $extra[ $kind ] ) && $name === $extra[ $kind ];
		};
		$options = static function ( $o ) use ( $is ) {
			if ( isset( $o['hook_extra'] ) && $is( $o['hook_extra'] ) ) {
				unset( $o['hook_extra']['temp_backup'] ); // We have our own.
			}
			return $o;
		};
		$load    = static function ( $reply, $package = '', $upgrader = null, $extra = array() ) use ( $is, $zip ) {
			return $is( $extra ) ? $zip : $reply;
		};
		$source  = static function ( $source, $remote = '', $upgrader = null, $extra = array() ) use ( $is, $last ) {
			return is_wp_error( $source ) || ! $is( $extra ) ? $source : $last( $source );
		};
		class_exists( 'WP_Ajax_Upgrader_Skin' ) || require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		add_filter( 'upgrader_package_options', $options, 5 );
		add_filter( 'upgrader_pre_download', $load, 5, 4 );
		add_filter( 'upgrader_source_selection', $source, PHP_INT_MAX, 4 );
		$skin = new WP_Ajax_Upgrader_Skin();
		$up   = 'plugin' === $kind ? new Plugin_Upgrader( $skin ) : new Theme_Upgrader( $skin );
		ob_start();
		try {
			$all = $up->bulk_upgrade( array( $name ), array( 'clear_update_cache' => false ) );
		} finally {
			ob_end_clean();
			remove_filter( 'upgrader_package_options', $options, 5 );
			remove_filter( 'upgrader_pre_download', $load, 5 );
			remove_filter( 'upgrader_source_selection', $source, PHP_INT_MAX );
		}
		$one = isset( $all[ $name ] ) ? $all[ $name ] : false;
		if ( is_array( $one ) ) {
			return '';
		}
		$errors = is_wp_error( $one ) ? $one : $skin->get_errors();
		$say    = is_wp_error( $errors ) && $errors->has_errors() ? GuardNgin_Text::short( $errors->get_error_message() ) : 'WordPress could not install it';
		// The reason itself is often in the data, such as "needs PHP 9".
		$more = is_wp_error( $errors ) ? $errors->get_error_data() : '';
		$say  = is_string( $more ) && strpos( $more, ' ' ) && false === strpos( $say, $more ) ? $more : $say;
		$say  = rtrim( GuardNgin_Text::short( wp_strip_all_tags( $say ) ), '. ' );
		return '' === $say ? 'the new files could not be written, the disk can be full' : $say;
	}
}
