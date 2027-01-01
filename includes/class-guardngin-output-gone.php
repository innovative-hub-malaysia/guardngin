<?php
/**
 * A plugin was switched off or deleted: its styles, scripts and words still stand in the saved pages of WP Rocket. WP Rocket only shows a
 * notice with a button. GuardNgin empties the saved pages by itself, some minutes later and once for several plugins.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';

/**
 * Class GuardNgin_Output_Gone
 */
class GuardNgin_Output_Gone {

	/**
	 * Option: at = when GuardNgin did this, off = plugin => when it went and since when it is on again (0 = it is not), told = WP Rocket's
	 * notice is there again. What is older than a day does not count, and an empty record is deleted.
	 */
	const RECORD = 'guardngin_gone_at';

	/** Seconds: a person often removes several plugins, one after the other. */
	const WAIT = 180;

	/** Not twice in this time. */
	const PAUSE = 600;

	/** So often in a day. All saved pages have to be made again each time, and a program can switch a plugin off and on all day. */
	const MOST = 3;

	/** The same plugin once in a day, or again when it was on for so long in between. */
	const REALLY = HOUR_IN_SECONDS;

	/** So many plugins are remembered. */
	const PLUGINS = 100;

	/** Plugins that write nothing into a page for visitors. Only those whose code was read. */
	const INSIDE = array( 'classic-editor', 'duplicator', 'health-check', 'regenerate-thumbnails', 'updraftplus', 'wp-crontrol' );

	/** WP Rocket's notice about plugins that were switched on or off. */
	const NOTICE = 'rocket_warning_plugin_modification';

	/**
	 * A plugin has gone.
	 *
	 * @param string $file Plugin.
	 */
	public static function plugin( $file ) {
		$rocket = defined( 'WP_ROCKET_FILE' ) ? plugin_basename( WP_ROCKET_FILE ) : 'wp-rocket/wp-rocket.php';
		if ( ! is_string( $file ) || in_array( $file, array( GUARDNGIN_BASENAME, $rocket ), true ) || in_array( dirname( $file ), self::INSIDE, true ) || ! function_exists( 'rocket_clean_domain' ) ) {
			return;
		}
		$r       = self::record();
		$planned = wp_next_scheduled( GuardNgin_Output::GONE );
		$was     = isset( $r['off'][ $file ] ) ? $r['off'][ $file ] : null;
		$short   = $was && time() - $was[1] < self::REALLY;
		if ( ! $planned && $was && ! $was[1] ) {
			return; // It was not on since then, such as when it is deleted some minutes after it was switched off. No new page has it.
		}
		if ( ! $planned && ( $short || count( $r['at'] ) >= self::MOST ) ) {
			// Not by itself. So the notice of WP Rocket is for a person again, once: WP Rocket shows it only to the one who did this.
			$r['told'] || self::notice( true );
			$r['told'] = true;
			if ( $short ) {
				$r['off'][ $file ][1] = 0;
			}
			update_option( self::RECORD, $r, false );
			return;
		}
		unset( $r['off'][ $file ] );
		$r['off'][ $file ] = array( time(), 0 );
		update_option( self::RECORD, $r, false );
		$planned || wp_schedule_single_event( max( time() + self::WAIT, $r['at'] ? min( time(), end( $r['at'] ) ) + self::PAUSE : 0 ), GuardNgin_Output::GONE );
	}

	/**
	 * A plugin is on again.
	 *
	 * @param string $file Plugin.
	 */
	public static function on( $file ) {
		$r = self::record();
		if ( is_string( $file ) && isset( $r['off'][ $file ] ) ) {
			$r['off'][ $file ][1] = time();
			update_option( self::RECORD, $r, false );
		}
	}

	/**
	 * What counts in the record today.
	 *
	 * @return array at, off, told. See RECORD.
	 */
	private static function record() {
		$r   = (array) get_option( self::RECORD, array() );
		$new = static function ( $time ) {
			// A clock that was wrong does not count.
			return $time > time() - DAY_IN_SECONDS && $time <= time() + HOUR_IN_SECONDS;
		};
		$off = array_filter(
			isset( $r['off'] ) ? (array) $r['off'] : array(),
			static function ( $one ) use ( $new ) {
				return is_array( $one ) && isset( $one[0], $one[1] ) && $new( $one[0] );
			}
		);
		return array(
			'at'   => array_values( array_filter( isset( $r['at'] ) ? (array) $r['at'] : array(), $new ) ),
			'off'  => array_slice( $off, - self::PLUGINS, null, true ),
			'told' => ! empty( $r['told'] ),
		);
	}

	/** In every round: a record in which nothing counts any more goes. */
	public static function tidy() {
		$r = self::record();
		if ( ! $r['at'] && ! $r['off'] && false !== get_option( self::RECORD ) ) {
			delete_option( self::RECORD );
		}
	}

	/** Empty the saved pages now. */
	public static function clear() {
		// The lock is not loaded in every request.
		if ( ! function_exists( 'rocket_clean_domain' ) || ! GuardNgin_Quiet::load( 'lock' ) ) {
			return;
		}
		foreach ( array( 'auto_updater.lock', 'core_updater.lock' ) as $lock ) {
			// WordPress updates something. It takes its lock away at the end, and an old one does not count.
			if ( (int) GuardNgin_Lock::fresh( $lock, 0 ) > time() - HOUR_IN_SECONDS ) {
				wp_schedule_single_event( time() + self::WAIT, GuardNgin_Output::GONE );
				return;
			}
		}
		$r = self::record();
		// Two requests can run the same timer at the same time: then the other one has just done it.
		if ( count( $r['at'] ) >= self::MOST || ( $r['at'] && abs( time() - end( $r['at'] ) ) < MINUTE_IN_SECONDS ) ) {
			return;
		}
		$r['at'][]  = time();
		$r['told'] = false;
		update_option( self::RECORD, $r, false );
		GuardNgin_Output::fresh();
		self::notice();
	}

	/**
	 * Something else has emptied all saved pages, such as the button of WP Rocket: then it is done.
	 *
	 * @param string $lang Only the pages of this language.
	 */
	public static function emptied( $lang = '' ) {
		$lang || ! GuardNgin_Quiet::load( 'once' ) || GuardNgin_Once::done(); // lane 155
		if ( ! $lang && wp_next_scheduled( GuardNgin_Output::GONE ) ) {
			wp_clear_scheduled_hook( GuardNgin_Output::GONE );
			self::notice();
		}
	}

	/**
	 * The notice of WP Rocket asks for what was just done. It goes in the way in which its own "Dismiss" does it, for every administrator.
	 *
	 * @param bool $show Take that back: a person has to press the button.
	 */
	private static function notice( $show = false ) {
		foreach ( get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 50 ) ) as $id ) {
			$boxes = array_filter( (array) get_user_meta( $id, 'rocket_boxes', true ) );
			if ( in_array( self::NOTICE, $boxes, true ) === $show ) {
				update_user_meta( $id, 'rocket_boxes', $show ? array_values( array_diff( $boxes, array( self::NOTICE ) ) ) : array_merge( $boxes, array( self::NOTICE ) ) );
			}
		}
	}
}
