<?php
/**
 * Switch a plugin on or off without losing what somebody else changes in the same moment.
 *
 * WordPress keeps all active plugins in one list. It reads the list, lets the plugin do its work, and writes the whole list back.
 * When a person switches another plugin off in between, the old list brings that plugin back, also GuardNgin itself. So here only the
 * one change goes into the list, as the list is in the moment of writing.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';
require_once __DIR__ . '/class-guardngin-lock.php';

/**
 * Class GuardNgin_Plugin_List
 */
class GuardNgin_Plugin_List {

	const SITE    = 'active_plugins';
	const NETWORK = 'active_sitewide_plugins';

	/**
	 * Was GuardNgin in the list when this request began? Not when another file loads it, or while it is switched on.
	 *
	 * @var bool
	 */
	public static $on = false;

	/** This file is loaded: keep what WordPress has started with. */
	public static function begin() {
		self::$on = in_array( GUARDNGIN_BASENAME, (array) get_option( self::SITE, array() ), true )
			|| ( is_multisite() && isset( ( (array) get_site_option( self::NETWORK, array() ) )[ GUARDNGIN_BASENAME ] ) );
	}

	/**
	 * Is this plugin active? From the database itself: what this request remembers can be old.
	 *
	 * @param string $file Plugin file.
	 * @return bool|null Null = the database does not say.
	 */
	public static function has( $file ) {
		$site = self::read( self::SITE );
		if ( ! is_array( $site ) ) {
			return null;
		}
		return in_array( $file, $site, true ) || ( is_multisite() && isset( ( (array) self::read( self::NETWORK ) )[ $file ] ) );
	}

	/**
	 * Was GuardNgin itself switched off since this request began?
	 *
	 * @return bool
	 */
	public static function gone() {
		return self::$on && false === self::has( GUARDNGIN_BASENAME );
	}

	/**
	 * May GuardNgin still change something?
	 *
	 * @return string Empty = yes, else a sentence.
	 */
	private static function stop() {
		if ( null === self::has( GUARDNGIN_BASENAME ) ) {
			return 'The database did not give the list of active plugins.';
		}
		return self::gone() ? 'GuardNgin itself was switched off in the meantime.' : '';
	}

	/**
	 * Switch ONE plugin on or off. What others change in the list in the meantime stays as they want it.
	 *
	 * @param callable $do     Calls activate_plugin() or deactivate_plugins() once.
	 * @param bool     $anyway Also when GuardNgin itself is switched off: something has to be put back.
	 * @return array stop = a sentence when GuardNgin was switched off, before it (then nothing was done) or during it. r = what $do gives
	 *               back.
	 */
	public static function change( callable $do, $anyway = false ) {
		$stop = $anyway ? '' : self::stop();
		if ( $stop ) {
			return array(
				'stop' => $stop,
				'r'    => null,
			);
		}
		$want  = array();
		$hooks = array();
		foreach ( is_multisite() ? array( self::SITE, self::NETWORK ) : array( self::SITE ) as $name ) {
			$from           = self::fresh( $name ); // WordPress reads this one from now on.
			$hook           = ( self::SITE === $name ? 'pre_update_option_' : 'pre_update_site_option_' ) . $name;
			$hooks[ $hook ] = static function ( $value, $old ) use ( $name, $from, &$want ) {
				if ( ! is_array( $value ) ) {
					return $value;
				}
				$want[ $name ] = array( self::less( $name, $from, $value ), self::less( $name, $value, $from ) );
				$left          = self::write( $name, $want[ $name ], $from, $value );
				return null === $left ? $old : $left; // The old value: then WordPress itself writes nothing.
			};
			add_filter( $hook, $hooks[ $hook ], PHP_INT_MAX, 2 );
		}
		try {
			$r = $do();
		} finally {
			foreach ( $hooks as $hook => $one ) {
				remove_filter( $hook, $one, PHP_INT_MAX );
			}
		}
		foreach ( $want as $name => $one ) {
			self::write( $name, $one ); // Another request may have written its old list over it.
		}
		return array(
			'stop' => $anyway ? '' : self::stop(),
			'r'    => $r,
		);
	}

	/**
	 * Put a change into the list that is in the database now. The old list in the condition lets only one process write at a time.
	 *
	 * @param string     $name  List.
	 * @param array[]    $want  What goes out, and what comes in.
	 * @param array|null $from  The list as WordPress has read it.
	 * @param array|null $value The list as WordPress wants to write it.
	 * @return array|null Null = it is in the database. Else it did not work, and this list is wanted.
	 */
	private static function write( $name, $want, $from = null, $value = null ) {
		$new = $value;
		for ( $n = 0; $n < 10; $n++ ) {
			$text = self::text( $name );
			$is   = maybe_unserialize( $text );
			if ( ! is_array( $is ) ) {
				return $new;
			}
			$rest = self::less( $name, $is, $want[0] );
			$more = self::less( $name, $want[1], $is );
			if ( ! $more && count( $rest ) === count( $is ) ) {
				self::fresh( $name );
				return null;
			}
			if ( $is === $from ) {
				$new = $value; // Nobody was here: exactly as WordPress writes it.
			} elseif ( self::NETWORK === $name ) {
				$new = $rest + $more;
			} else {
				$new = array_merge( $rest, $more );
				$more && sort( $new ); // As WordPress.
			}
			$done = self::swap( $name, $text, $new );
			if ( false === $done ) {
				return $new;
			}
			if ( $done ) {
				self::fresh( $name );
				self::tell( $name, $is, $new );
				return null;
			}
		}
		return $new;
	}

	/**
	 * What is in the first list and not in the second one? The list of a network has the plugins as keys.
	 *
	 * @param string $name List.
	 * @param array  $a    First.
	 * @param array  $b    Second.
	 * @return array
	 */
	private static function less( $name, $a, $b ) {
		return self::NETWORK === $name ? array_diff_key( $a, $b ) : array_values( array_diff( $a, $b ) );
	}

	/**
	 * The list in the database.
	 *
	 * @param string $name List.
	 * @return mixed
	 */
	private static function read( $name ) {
		return maybe_unserialize( self::text( $name ) );
	}

	/**
	 * The list as it is in the table, past everything that WordPress remembers.
	 *
	 * @param string $name List.
	 * @return string|null
	 */
	private static function text( $name ) {
		return GuardNgin_Quiet::run(
			static function () use ( $name ) {
				global $wpdb;
				return $wpdb->get_var(
					self::SITE === $name
					? $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", $name )
					: $wpdb->prepare( "SELECT meta_value FROM $wpdb->sitemeta WHERE meta_key = %s AND site_id = %d", $name, get_current_network_id() )
				);
			}
		);
	}

	/**
	 * Write the new list when the old one is still there.
	 *
	 * @param string $name List.
	 * @param string $old  Text in the table.
	 * @param array  $new  New list.
	 * @return int|false Rows. 0 = somebody was faster.
	 */
	private static function swap( $name, $old, $new ) {
		return GuardNgin_Quiet::run(
			static function () use ( $name, $old, $new ) {
				global $wpdb;
				return $wpdb->query(
					self::SITE === $name
					? $wpdb->prepare( "UPDATE $wpdb->options SET option_value = %s WHERE option_name = %s AND option_value = %s", maybe_serialize( $new ), $name, $old )
					: $wpdb->prepare( "UPDATE $wpdb->sitemeta SET meta_value = %s WHERE meta_key = %s AND meta_value = %s AND site_id = %d", maybe_serialize( $new ), $name, $old, get_current_network_id() )
				);
			},
			false
		);
	}

	/**
	 * Let WordPress forget the list and read it again.
	 *
	 * @param string $name List.
	 * @return array
	 */
	private static function fresh( $name ) {
		if ( self::SITE === $name ) {
			return (array) GuardNgin_Lock::fresh( $name, array() );
		}
		wp_cache_delete( get_current_network_id() . ':' . $name, 'site-options' );
		return (array) get_site_option( $name, array() );
	}

	/**
	 * Other plugins hear of it as when WordPress writes the list.
	 *
	 * @param string $name List.
	 * @param array  $old  Old list.
	 * @param array  $new  New list.
	 */
	private static function tell( $name, $old, $new ) {
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- all of WordPress.
		if ( self::SITE === $name ) {
			do_action( 'update_option', $name, $old, $new );
			do_action( "update_option_{$name}", $old, $new, $name );
			do_action( 'updated_option', $name, $old, $new );
		} else {
			do_action( "update_site_option_{$name}", $name, $new, $old, get_current_network_id() );
			do_action( 'update_site_option', $name, $new, $old, get_current_network_id() );
		}
		// phpcs:enable
	}
}

GuardNgin_Plugin_List::begin();
