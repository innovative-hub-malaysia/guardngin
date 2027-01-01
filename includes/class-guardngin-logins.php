<?php
/**
 * Logins of administrators that are older than 7 days end at night. "Remember me" keeps a login for two weeks, also on a
 * computer that somebody else uses now.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Logins
 */
class GuardNgin_Logins {

	const DAYS = 7;

	/**
	 * Everybody who can manage this website, straight from the database: a hack can hide a user in wp-admin.
	 *
	 * @return array|null Ids, null = the database did not answer.
	 */
	private static function people() {
		global $wpdb;
		$words = array( '"manage_options"' );
		foreach ( wp_roles()->roles as $name => $role ) {
			empty( $role['capabilities']['manage_options'] ) || $words[] = '"' . $name . '"';
		}
		$like = array();
		foreach ( $words as $word ) {
			$like[] = '%' . $wpdb->esc_like( $word ) . '%';
		}
		$ids   = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM $wpdb->usermeta WHERE meta_key = %s AND ( " . implode( ' OR ', array_fill( 0, count( $like ), 'meta_value LIKE %s' ) ) . ' )', array_merge( array( $wpdb->get_blog_prefix() . 'capabilities' ), $like ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$error = $wpdb->last_error;
		foreach ( is_multisite() ? get_super_admins() : array() as $login ) {
			$user = get_user_by( 'login', $login );
			$user && $ids[] = $user->ID;
		}
		return $error ? null : array_values(
			array_filter(
				array_unique( array_map( 'intval', $ids ) ),
				static function ( $id ) {
					return user_can( $id, 'manage_options' );
				}
			)
		);
	}

	/**
	 * Are the logins where WordPress keeps them? A plugin can keep them in another place.
	 *
	 * @return bool
	 */
	private static function is_usual() {
		return 'WP_User_Meta_Session_Tokens' === apply_filters( 'session_token_manager', 'WP_User_Meta_Session_Tokens' );
	}

	/**
	 * The same, when their logins are where WordPress keeps them.
	 *
	 * @return array|null Ids. Null = the database did not answer, or a plugin keeps the logins in another place.
	 */
	private static function readable() {
		return self::is_usual() ? self::people() : null;
	}

	/**
	 * Their saved logins.
	 *
	 * @param int $id User.
	 * @return array umeta_id => text, as it is in the database.
	 */
	private static function saved( $id ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id, meta_value FROM $wpdb->usermeta WHERE user_id = %d AND meta_key = 'session_tokens'", $id ) ) as $row ) {
			$out[ (int) $row->umeta_id ] = (string) $row->meta_value;
		}
		return $out;
	}

	/**
	 * The same text without the old logins.
	 *
	 * @param string $text Saved logins of one user.
	 * @return array Number of old logins, text without them.
	 */
	private static function without( $text ) {
		$all = @unserialize( $text, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.PHP.NoSilencedErrors -- this is how WordPress saves it.
		if ( ! is_array( $all ) ) {
			return array( 0, $text );
		}
		// The person who clicks "Check and fix" is not thrown out in the middle of the work. The next night does it.
		$mine = is_user_logged_in() ? hash( 'sha256', wp_get_session_token() ) : '';
		$n    = 0;
		foreach ( $all as $key => $one ) {
			if ( (string) $key !== $mine && is_array( $one ) && isset( $one['login'], $one['expiration'] ) && $one['login'] < time() - self::DAYS * DAY_IN_SECONDS && $one['expiration'] > time() ) {
				unset( $all[ $key ] );
				++$n;
			}
		}
		return array( $n, $n ? serialize( $all ) : $text ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * The point.
	 *
	 * @return array Items.
	 */
	public static function points() {
		$t      = 'GuardNgin_Tools';
		$people = self::readable();
		if ( null === $people ) {
			// The database can answer again tomorrow, the plugin stays.
			return array( $t::item( 'security-old-logins', 'info', 'Old logins of administrators could not be read', 'A plugin may keep the logins in another place. Then GuardNgin does not end them.' ) + array( 'unknown' => self::is_usual() ? 'try' : 'never' ) );
		}
		$n = 0;
		foreach ( $people as $id ) {
			foreach ( self::saved( $id ) as $text ) {
				$n += self::without( $text )[0];
			}
		}
		return array(
			$n
				? $t::item( 'security-old-logins', 'fix', 'Logins of administrators that are older than ' . self::DAYS . ' days: ' . $n, 'Such a login can still be open on an old computer. GuardNgin ends it, and the person logs in again.', 'end-old-logins' )
				: $t::item( 'security-old-logins', 'ok', 'No administrator is logged in for more than ' . self::DAYS . ' days', 'GuardNgin ends older logins at night.' ),
		);
	}

	/**
	 * End them. A login that WordPress saves at the same moment is not lost: the text must be the one that was read.
	 *
	 * @return array ok, message.
	 */
	public static function end() {
		global $wpdb;
		$n      = 0;
		$left   = 0;
		$people = self::readable();
		if ( null === $people ) {
			return array( 'ok' => false, 'message' => 'The logins of administrators could not be read. Nothing was changed.', 'later' => 1 );
		}
		foreach ( $people as $id ) {
			foreach ( array_keys( self::saved( $id ) ) as $row ) {
				for ( $try = 0; $try < 3; $try++ ) {
					$now                = self::saved( $id );
					list( $old, $text ) = isset( $now[ $row ] ) ? self::without( $now[ $row ] ) : array( 0, '' );
					if ( ! $old ) {
						continue 2;
					}
					// Not "=" alone: for the database "a" and "A" can be the same.
					$done = $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->usermeta SET meta_value = %s WHERE umeta_id = %d AND CAST( meta_value AS BINARY ) = CAST( %s AS BINARY )", $text, $row, $now[ $row ] ) );
					wp_cache_delete( $id, 'user_meta' );
					if ( $done ) {
						$n += $old;
						continue 2;
					}
				}
				++$left;
			}
		}
		return $n || ! $left
			? array( 'ok' => true, 'message' => 'Logins of administrators that ended because they were older than ' . self::DAYS . ' days: ' . $n . '.' )
			: array( 'ok' => false, 'message' => 'The database did not keep the change.', 'later' => 1 );
	}
}
