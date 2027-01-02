<?php
/**
 * The database before an update: the settings, and the tables of the plugin that is updated.
 *
 * The copy is made and put back only while the website is closed for this update (guard.php). Nobody else writes then, so no
 * enquiry and no order can get lost. The copies are tables in the same database, never a file: settings hold passwords.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Update_Data
 */
class GuardNgin_Update_Data {

	/** Tables of a plugin up to this size are copied. With more, a new backup must be there. */
	const LARGEST = 64 * MB_IN_BYTES;

	/** Middle of the name of a copy, after the prefix of WordPress. */
	const NAME = 'gnup_';

	/** Settings that belong to somebody else than the plugin: they are not in the copy. */
	const NOT = "option_name LIKE 'guardngin%%' OR option_name LIKE 'external_updates-%%' OR option_name LIKE '\\_transient\\_%%' OR option_name LIKE '\\_site\\_transient\\_%%' OR option_name LIKE '%%.lock' OR option_name = 'cron' OR option_name LIKE 'updraft\\_jobdata\\_%%' OR option_name IN ('updraft_backup_history','updraft_last_backup')";

	/** Tables of WordPress itself. Not from $wpdb->tables: plugins add their own ones there. */
	const CORE = array( 'posts', 'postmeta', 'comments', 'commentmeta', 'links', 'options', 'terms', 'termmeta', 'term_taxonomy', 'term_relationships', 'users', 'usermeta', 'blogs', 'blogmeta', 'signups', 'site', 'sitemeta', 'registration_log' );

	/**
	 * Name of a table without the prefix. In a network the number of the website is in front too.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function bare( $name ) {
		global $wpdb;
		return (string) preg_replace( '~^\d+_~', '', substr( $name, strlen( $wpdb->base_prefix ) ) );
	}

	/**
	 * Tables of WordPress itself and of GuardNgin are never the ones of a plugin.
	 *
	 * @return array Name => bytes, of all other tables with the prefix of this website.
	 */
	public static function others() {
		global $wpdb;
		$out  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ), ARRAY_A ) as $row ) {
			$name = (string) $row['Name'];
			// A view has no engine.
			if ( empty( $row['Engine'] ) || in_array( self::bare( $name ), self::CORE, true ) || 0 === strpos( $name, $wpdb->base_prefix . self::NAME ) ) {
				continue;
			}
			$out[ $name ] = (int) $row['Data_length'] + (int) $row['Index_length'];
		}
		return $out;
	}

	/**
	 * Tables whose name stands in the PHP files of this folder.
	 *
	 * @param string $dir Folder of the plugin.
	 * @return array Name => bytes.
	 */
	public static function of( $dir ) {
		global $wpdb;
		$all   = self::others();
		$short = array();
		foreach ( array_keys( $all ) as $name ) {
			$bare = self::bare( $name );
			if ( strlen( $bare ) > 2 ) {
				$short[ $bare ][] = $name;
			}
		}
		$found = array();
		$files = $short ? GuardNgin_Pack::files( $dir ) : array();
		foreach ( (array) $files as $file => $size ) {
			if ( $size <= 0 || $size > 5 * MB_IN_BYTES || '.php' !== substr( $file, -4 ) ) {
				continue;
			}
			$text = (string) file_get_contents( $dir . '/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a file on the disk.
			foreach ( $short as $bare => $names ) {
				if ( false !== strpos( $text, (string) $bare ) && preg_match( '~(?<![A-Za-z0-9])' . preg_quote( (string) $bare, '~' ) . '(?![A-Za-z0-9_])~', $text ) ) {
					$found = array_merge( $found, $names );
					unset( $short[ $bare ] );
				}
			}
			if ( ! $short ) {
				break;
			}
		}
		return array_intersect_key( $all, array_flip( $found ) );
	}

	/**
	 * Copy the settings and these tables.
	 *
	 * @param array $tables Names.
	 * @return array|null What restore() needs. Null = it did not work, and nothing is left of it.
	 */
	public static function copy( $tables ) {
		global $wpdb;
		self::clean();
		$map = array( 'options' => $wpdb->options, 'copies' => array(), 'before' => array_keys( self::others() ) );
		$ok  = true;
		foreach ( array_merge( array( $wpdb->options ), $tables ) as $n => $table ) {
			$copy = $wpdb->base_prefix . self::NAME . $n;
			$ok   = $ok && false !== $wpdb->query( "CREATE TABLE `$copy` LIKE `$table`" ); // phpcs:ignore WordPress.DB -- names of tables from the database.
			$ok   = $ok && false !== $wpdb->query( "INSERT INTO `$copy` SELECT * FROM `$table`" . ( $n ? '' : ' WHERE NOT (' . str_replace( '%%', '%', self::NOT ) . ')' ) ); // phpcs:ignore WordPress.DB
			$ok   = $ok && ( ! $n || self::count( $copy ) === self::count( $table ) );
			if ( ! $ok ) {
				self::clean();
				return null;
			}
			$map['copies'][ $table ] = $copy;
		}
		return $map;
	}

	/**
	 * Rows of a table.
	 *
	 * @param string $table Name.
	 * @return int
	 */
	private static function count( $table ) {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table`" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * How a table is built, without the number of its next row.
	 *
	 * @param string $table Name.
	 * @return string Empty = there is no such table.
	 */
	private static function built( $table ) {
		global $wpdb;
		$row = $wpdb->get_row( "SHOW CREATE TABLE `$table`", ARRAY_N ); // phpcs:ignore WordPress.DB
		return isset( $row[1] ) ? (string) preg_replace( array( '~^CREATE TABLE `[^`]+`~', '~ AUTO_INCREMENT=\d+~', '~,?\s*CONSTRAINT `[^`]+` FOREIGN KEY[^\n]*~' ), '', $row[1] ) : '';
	}

	/**
	 * How the tables of a plugin are built, as one checksum. When it changes, an older version cannot read them any more.
	 *
	 * @param array $tables Name => bytes.
	 * @return string
	 */
	public static function shape( $tables ) {
		$out = array();
		ksort( $tables );
		foreach ( array_keys( $tables ) as $table ) {
			$out[ $table ] = self::built( $table );
		}
		return md5( (string) wp_json_encode( $out ) );
	}

	/**
	 * Checksum of the rows.
	 *
	 * @param string $table Name.
	 * @return string
	 */
	private static function sum( $table ) {
		global $wpdb;
		$row = $wpdb->get_row( "CHECKSUM TABLE `$table`", ARRAY_A ); // phpcs:ignore WordPress.DB
		return isset( $row['Checksum'] ) ? (string) $row['Checksum'] : '';
	}

	/**
	 * Tables that are not as they were, and new ones.
	 *
	 * @param array $map From copy().
	 * @return array changed, new: names.
	 */
	public static function changed( $map ) {
		$out = array( 'changed' => array(), 'new' => array_values( array_diff( array_keys( self::others() ), $map['before'] ) ) );
		foreach ( $map['copies'] as $table => $copy ) {
			if ( $table !== $map['options'] && ( self::built( $table ) !== self::built( $copy ) || self::sum( $table ) !== self::sum( $copy ) ) ) {
				$out['changed'][] = $table;
			}
		}
		return $out;
	}

	/**
	 * An enquiry or an order that somebody sent at the moment when the website was closed: its request went on, so it is not in the copy. It
	 * comes into the copy before the table is put back.
	 *
	 * @param string $table Table.
	 * @param string $copy  Its copy.
	 */
	private static function carry( $table, $copy ) {
		global $wpdb;
		if ( ! isset( GuardNgin_Update_Calm::TABLES[ self::bare( $table ) ] ) ) {
			return;
		}
		$key   = '';
		$names = array();
		$there = (array) $wpdb->get_col( "SHOW COLUMNS FROM `$copy`" ); // phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( "SHOW COLUMNS FROM `$table`" ) as $c ) { // phpcs:ignore WordPress.DB
			if ( in_array( $c->Field, $there, true ) && ! preg_match( '~GENERATED~i', $c->Extra ) ) {
				$names[] = '`' . str_replace( '`', '``', $c->Field ) . '`';
				$key     = preg_match( '~auto_increment~i', $c->Extra ) ? end( $names ) : $key;
			}
		}
		$last = '' === $key ? null : $wpdb->get_var( "SELECT COALESCE( MAX( $key ), 0 ) FROM `$copy`" ); // phpcs:ignore WordPress.DB
		if ( is_numeric( $last ) ) {
			$names = implode( ', ', $names );
			$wpdb->query( "INSERT INTO `$copy` ( $names ) SELECT $names FROM `$table` WHERE $key > " . (int) $last ); // phpcs:ignore WordPress.DB
		}
	}

	/**
	 * Put the settings and the tables back. When PHP was killed in the middle, it is done again: every copy stays until its table is
	 * right.
	 *
	 * @param array $map  From copy().
	 * @param bool  $stay The update goes on after this, so the copies can be needed a second time.
	 * @return bool
	 */
	public static function restore( $map, $stay = false ) {
		global $wpdb;
		$ok = true;
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0' ); // phpcs:ignore WordPress.DB
		foreach ( $map['copies'] as $table => $copy ) {
			if ( '' === self::built( $copy ) ) {
				continue; // This one took its place already.
			}
			if ( $table === $map['options'] ) {
				$not = str_replace( '%%', '%', self::NOT );
				$ok  = false !== $wpdb->query( "DELETE FROM `$table` WHERE NOT ($not) AND option_name NOT IN ( SELECT option_name FROM `$copy` )" ) && $ok; // phpcs:ignore WordPress.DB
				$ok  = false !== $wpdb->query( "INSERT INTO `$table` ( option_name, option_value, autoload ) SELECT c.option_name, c.option_value, c.autoload FROM `$copy` c ON DUPLICATE KEY UPDATE option_value = VALUES( option_value ), autoload = VALUES( autoload )" ) && $ok; // phpcs:ignore WordPress.DB
				continue;
			}
			$was = self::built( $copy );
			$is  = self::built( $table );
			'' === $is || self::carry( $table, $copy );
			if ( $was === $is && self::sum( $table ) === self::sum( $copy ) ) {
				continue;
			}
			if ( $was === $is ) {
				$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB
				$one = false !== $wpdb->query( "DELETE FROM `$table`" ) && false !== $wpdb->query( "INSERT INTO `$table` SELECT * FROM `$copy`" ); // phpcs:ignore WordPress.DB
				$wpdb->query( $one ? 'COMMIT' : 'ROLLBACK' ); // phpcs:ignore WordPress.DB
			} else {
				$from = $copy;
				$one  = true;
				$wpdb->query( "DROP TABLE IF EXISTS `{$copy}_new`, `{$copy}_put`" ); // phpcs:ignore WordPress.DB
				if ( $stay ) {
					$from = $copy . '_put';
					$one  = false !== $wpdb->query( "CREATE TABLE `$from` LIKE `$copy`" ) && false !== $wpdb->query( "INSERT INTO `$from` SELECT * FROM `$copy`" ); // phpcs:ignore WordPress.DB
				}
				$one = $one && false !== $wpdb->query( 'RENAME TABLE ' . ( '' === $is ? '' : "`$table` TO `{$copy}_new`, " ) . "`$from` TO `$table`" ); // phpcs:ignore WordPress.DB
			}
			$ok = $one && $ok;
		}
		// Made by the new version in the last minute, while the website was closed: nothing of a visitor is in them.
		foreach ( self::changed( array( 'copies' => array() ) + $map )['new'] as $table ) {
			$ok = false !== $wpdb->query( "DROP TABLE `$table`" ) && $ok; // phpcs:ignore WordPress.DB
		}
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 1' ); // phpcs:ignore WordPress.DB
		wp_cache_flush();
		return $ok;
	}

	/**
	 * Delete the copies.
	 */
	public static function clean() {
		global $wpdb;
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->base_prefix . self::NAME ) . '%' ) ) as $table ) {
			if ( preg_match( '~^' . preg_quote( $wpdb->base_prefix . self::NAME, '~' ) . '\d+(_new|_put)?$~D', $table ) ) {
				$wpdb->query( "DROP TABLE `$table`" ); // phpcs:ignore WordPress.DB
			}
		}
	}
}
