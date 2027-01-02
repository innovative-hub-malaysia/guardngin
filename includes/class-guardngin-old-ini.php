<?php
/**
 * An old wp-content/php.ini that only opens what the hosting company has closed. Such a file is often left by an old break-in, and nothing
 * on a website needs it. It goes by itself, with a copy and Undo, and the pages are compared. Only this one place, and only when every
 * line of it is one of these settings. Every other settings file is only reported, see GuardNgin_Check_Security::opened().
 *
 * The copy, the comparison, the way back after a kill and Undo are those of GuardNgin_Leftovers.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';

/**
 * Class GuardNgin_Old_Ini
 */
class GuardNgin_Old_Ini {

	/** The fix. */
	const FIX = 'old-php-ini';

	/** The file, in the folder of WordPress. */
	const NAME = 'wp-content/php.ini';

	/** Option: time of the deletion, day of the file, clean = no other sign of a break-in, sure. */
	const OPTION = 'guardngin_old_ini';

	/** The point that reports such files, and that this takes away. */
	const SIGN = 'security-php-opened';

	/** So many days the notice stays. As long as the copy. */
	const DAYS = 30;

	/** A younger file is no rest of an old break-in: somebody can be here now, so it is only reported. */
	const AGE = 90 * DAY_IN_SECONDS;

	/** A larger file is not one of these. The real one has 111 bytes. */
	const MAX = 2048;

	/** Every setting that may be in it, and the values that open something. disable_functions must be there. */
	const LINES = array(
		'disable_functions' => array( 'none' ),
		'safe_mode'         => array( 'off', '0' ),
		'safe_mode_gid'     => array( 'off', '0' ),
		'open_basedir'      => array( 'off', 'none' ),
		'exec'              => array( 'on', '1' ),
		'shell_exec'        => array( 'on', '1' ),
	);

	/**
	 * Is every line one of these settings with a value that opens something?
	 *
	 * @param string $text Content.
	 * @return bool
	 */
	public static function fits( $text ) {
		$has = array();
		foreach ( strlen( $text ) > self::MAX ? array( 'x' ) : preg_split( '~\r\n|\r|\n~', $text ) as $line ) {
			$line = trim( $line, " \t" );
			if ( '' === $line || ( preg_match( '~^[;#][\t\x20-\x7e]*$~D', $line ) && false === strpos( $line, '<?' ) ) ) {
				continue;
			}
			if ( ! preg_match( '~^([a-z_]+)[ \t]*=[ \t]*([a-z0-9]+)$~iD', $line, $m ) ) {
				return false;
			}
			$key = strtolower( $m[1] );
			if ( ! isset( self::LINES[ $key ] ) || ! in_array( strtolower( $m[2] ), self::LINES[ $key ], true ) ) {
				return false;
			}
			$has[ $key ] = true;
		}
		return isset( $has['disable_functions'] );
	}

	/**
	 * Is there another open sign of a break-in? Then nothing goes: this file can be a proof together with it.
	 *
	 * @param bool $all Also one that somebody answered with "Ignore".
	 * @return array|null Item.
	 */
	public static function other( $all = false ) {
		$ignored = $all ? array() : GuardNgin_Results::ignored();
		foreach ( GuardNgin_Results::results() as $r ) {
			foreach ( isset( $r['items'] ) ? $r['items'] : array() as $i ) {
				if ( self::SIGN !== $i['id'] && GuardNgin_Results::is_sign( $i ) && ! in_array( $i['id'], $ignored, true ) ) {
					return $i;
				}
			}
		}
		return null;
	}

	/**
	 * Has GuardNgin looked everywhere for other signs, in the last two days, and found none?
	 *
	 * @return bool
	 */
	private static function is_clean() {
		$all = GuardNgin_Results::results();
		foreach ( array( 'hacked', 'security', 'files' ) as $id ) {
			if ( empty( $all[ $id ]['items'] ) || empty( $all[ $id ]['time'] ) || $all[ $id ]['time'] < time() - 2 * DAY_IN_SECONDS ) {
				return false;
			}
			foreach ( $all[ $id ]['items'] as $i ) {
				if ( isset( $i['unknown'] ) || isset( $i['unseen'] ) ) {
					return false;
				}
			}
		}
		return ! self::other( true );
	}

	/**
	 * Is the file one that may go?
	 *
	 * @return string Its sum. Empty = no.
	 */
	private static function sum() {
		$look = GuardNgin_Leftovers::look( self::NAME );
		return 'good' === $look['is'] && $look['time'] < time() - self::AGE ? $look['sum'] : '';
	}

	/**
	 * Does it go by itself?
	 *
	 * @param array $found Full paths of all settings files that open something.
	 * @return bool
	 */
	public static function goes( $found ) {
		if ( array( wp_normalize_path( WP_CONTENT_DIR . '/php.ini' ) ) !== array_values( $found ) || ( is_multisite() && ! is_main_site() ) ) {
			return false;
		}
		// It is here again after GuardNgin had deleted it: somebody writes it now, and that is a sign.
		if ( get_option( self::OPTION ) || in_array( self::SIGN, GuardNgin_Results::ignored(), true ) || GuardNgin_Fix_Log::off( self::FIX ) ) {
			return false;
		}
		// Without a look for other signs in the last days nobody knows whether this one stands alone.
		$all = GuardNgin_Results::results();
		if ( empty( $all['hacked']['items'] ) || empty( $all['hacked']['time'] ) || $all['hacked']['time'] < time() - 9 * DAY_IN_SECONDS ) {
			return false;
		}
		return GuardNgin_Sight::can( ...GuardNgin_Leftovers::NEED_PHP ) && self::sum() && ! self::other();
	}

	/**
	 * The point while it is still there.
	 *
	 * @param string $say The file, what it opens and its day.
	 * @return array Item.
	 */
	public static function item( $say ) {
		return GuardNgin_Tools::item( 'security-php-old', 'fix', 'An old settings file of PHP opens closed functions', $say . '. Nothing on a website needs it, and an old break-in often leaves such a file. GuardNgin makes a copy, deletes it and tests the website. It does this by itself in the next night. The copy stays for 30 days, with Undo in History.', self::FIX );
	}

	/**
	 * The notice after it went.
	 *
	 * @return array One item, or none.
	 */
	public static function notice() {
		$was = get_option( self::OPTION );
		if ( ! is_array( $was ) || ! isset( $was['time'], $was['day'], $was['clean'] ) || $was['time'] < time() - self::DAYS * DAY_IN_SECONDS || GuardNgin_Sight::there( ABSPATH . self::NAME ) ) {
			return array();
		}
		return array( GuardNgin_Tools::item( 'security-php-gone', 'info', 'An old settings file of PHP was deleted', 'On ' . wp_date( 'Y-m-d', $was['time'] ) . ' GuardNgin deleted ' . self::NAME . ', from ' . wp_date( 'Y-m-d', $was['day'] ) . '. It opened functions of PHP that the hosting company has closed. Such a file often comes from an old break-in.' . ( $was['clean'] ? ' GuardNgin found no other sign of one.' : '' ) . ' There is nothing to do. A copy stays until ' . wp_date( 'Y-m-d', $was['time'] + self::DAYS * DAY_IN_SECONDS ) . ', with Undo in History.' ) );
	}

	/**
	 * Delete it.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function delete() {
		$r = GuardNgin_Leftovers::delete(
			self::FIX,
			static function () {
				$sum = self::other() ? '' : self::sum();
				return $sum ? array( self::NAME => $sum ) : array();
			}
		);
		if ( $r['ok'] && ! empty( $r['old']['files'][ self::NAME ] ) ) {
			update_option( self::OPTION, array( 'time' => time(), 'day' => (int) $r['old']['files'][ self::NAME ]['time'], 'clean' => self::is_clean() ), false );
		}
		return $r;
	}

	/**
	 * Undo of a person.
	 *
	 * @param array $files See GuardNgin_Leftovers::undo().
	 * @return array ok, message.
	 */
	public static function undo( $files ) {
		$r = GuardNgin_Leftovers::undo( $files );
		$r['ok'] && delete_option( self::OPTION );
		return array_diff_key( $r, array( 'open' => 1 ) );
	}
}
