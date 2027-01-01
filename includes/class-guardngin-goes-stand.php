<?php
/**
 * Lane 156: the small parts of the standard settings (1.6.0) that class-guardngin-backup-space.php, class-guardngin-backup-new.php and
 * class-guardngin-standard-updraft.php ask for. These three came forward for one setting, the backup of every week. Their frame did not:
 * nothing else of it works in this version.
 *
 * Only loaded while the real classes are not there, see class-guardngin-goes-backup.php. The names, the values and the option are the same
 * as in 1.6.0, so that version goes on with what this one has written. This file goes when they come.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Standard
 */
class GuardNgin_Standard {

	/** Option: id of a plugin => what is known about its settings. */
	const OPTION = 'guardngin_standard';

	/**
	 * What is known about the settings of one plugin.
	 *
	 * @param string $id Id.
	 * @return array agreed (0 = a person has not decided about the other settings), first, seen and look (values of the last look, and its
	 *               time), moved, back, kept (values that a person wants to keep), refused, later, own (values that GuardNgin has set by
	 *               itself).
	 */
	public static function state( $id ) {
		$all = GuardNgin_Lock::fresh( self::OPTION, array() );
		$one = is_array( $all ) && isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : array();
		return $one + array( 'agreed' => 0, 'first' => array(), 'seen' => array(), 'look' => 0, 'moved' => array(), 'back' => array(), 'kept' => array(), 'refused' => array(), 'later' => array(), 'own' => array() );
	}

	/**
	 * Keep it.
	 *
	 * @param string $id  Id.
	 * @param array  $new Parts that are new.
	 */
	public static function save( $id, $new ) {
		if ( GuardNgin_Runner::readonly() ) {
			return;
		}
		$was        = self::state( $id );
		$all        = get_option( self::OPTION, array() );
		$all        = is_array( $all ) ? $all : array();
		$all[ $id ] = $new + $was;
		$all[ $id ] === $was || update_option( self::OPTION, $all, false );
	}

	/**
	 * Are two values of a setting the same? Plugins save on and off as true, 1, "1", "" or 0.
	 *
	 * @param mixed $a One.
	 * @param mixed $b The other one.
	 * @return bool
	 */
	public static function same( $a, $b ) {
		$plain = static function ( $value ) {
			return true === $value ? '1' : ( null === $value || false === $value || '0' === (string) $value ? '' : (string) $value );
		};
		return is_array( $a ) || is_array( $b ) ? $a === $b : $plain( $a ) === $plain( $b );
	}
}

/**
 * Class GuardNgin_Standard_Timer
 */
class GuardNgin_Standard_Timer {

	/** Option: the work of the frame. In this version it is never there. */
	const OPEN = 'guardngin_standard_open';
}

/**
 * Class GuardNgin_Standard_Install
 */
class GuardNgin_Standard_Install {

	/**
	 * Other plugins that make backups: folder => name. Two of them at once fill the disk. ManageWP is not one of them: nobody may count on a
	 * backup from there.
	 */
	const PLUGINS = array(
		'updraft' => array(
			'others' => array(
				'all-in-one-wp-migration'    => 'All-in-One WP Migration',
				'boldgrid-backup'            => 'Total Upkeep',
				'boldgrid-backup-premium'    => 'Total Upkeep Premium',
				'backwpup'                   => 'BackWPup',
				'backwpup-pro'               => 'BackWPup Pro',
				'duplicator'                 => 'Duplicator',
				'duplicator-pro'             => 'Duplicator Pro',
				'wpvivid-backuprestore'      => 'WPvivid',
				'wpvivid-backup-pro'         => 'WPvivid Pro',
				'jetpack-backup'             => 'Jetpack Backup',
				'vaultpress'                 => 'VaultPress',
				'blogvault-real-time-backup' => 'BlogVault',
				'backup'                     => 'JetBackup',
				'backup-backup'              => 'Backup Migration',
				'wp-staging'                 => 'WP Staging',
				'wp-staging-pro'             => 'WP Staging Pro',
				'xcloner-backup-and-restore' => 'XCloner',
				'backupbuddy'                => 'Solid Backups',
				'solid-backups'              => 'Solid Backups',
				'snapshot-backups'           => 'Snapshot',
				'wp-time-capsule'            => 'WP Time Capsule',
				'wp-backitup'                => 'WP BackItUp',
				'wp-database-backup'         => 'WP Database Backup',
				'wp-db-backup'               => 'Database Backup for WordPress',
				'backupwordpress'            => 'BackUpWordPress',
				'everest-backup'             => 'Everest Backup',
			),
		),
	);
}

/**
 * Class GuardNgin_Backup_Look
 */
class GuardNgin_Backup_Look {

	/** The parts of a backup. */
	const NAMES = array( 'plugins', 'themes', 'uploads', 'others', 'mu-plugins', 'wpcore', 'more' );

	/**
	 * The files of a backup. Those that the paid version adds later stand in the same lists.
	 *
	 * @param array $b Entry of UpdraftPlus.
	 * @return array Each one part, name.
	 */
	public static function files( $b ) {
		$out = array();
		foreach ( $b as $part => $names ) {
			if ( ! preg_match( '~^(?:db\d*|' . implode( '|', self::NAMES ) . ')$~D', (string) $part ) ) {
				continue;
			}
			foreach ( (array) $names as $name ) {
				$out[] = array( $part, basename( (string) $name ) );
			}
		}
		return $out;
	}
}

/**
 * Class GuardNgin_Backup_Old
 */
class GuardNgin_Backup_Old {

	/**
	 * MB of old backups that UpdraftPlus does not know. This version does not look for them.
	 *
	 * @return int
	 */
	public static function size() {
		return 0;
	}
}
