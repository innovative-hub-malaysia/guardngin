<?php
/**
 * All-In-One Security can add its own part to the login keys of WordPress and change it every week ("Enable salt
 * postfix"). That does not go together with a page cache: the form keys in the saved pages are old then.
 *
 * Here this one setting is switched off, and on again with Undo. Every change of it changes the keys at once, so the page
 * cache is cleared in the same step, and everybody who is logged in has to log in again.
 *
 * All-In-One Security reads the setting when it starts. So the request that changes it proves nothing: a new one does.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Login_Keys
 */
class GuardNgin_Login_Keys {

	/** Option with all settings of All-In-One Security, the name of this one in it, and the timer that makes new keys. */
	const OPTION = 'aio_wp_security_configs';
	const NAME   = 'aiowps_enable_salt_postfix';
	const TIMER  = 'aios_change_auth_keys_and_salt';

	const LOGIN = ' Everybody who was logged in has to log in once more.';

	/**
	 * Is the setting on? In a network the one of the main site counts for all sites, so the others say nothing.
	 *
	 * @return bool
	 */
	public static function is_on() {
		return self::is_here() && self::value( get_option( self::OPTION ) );
	}

	/**
	 * Is All-In-One Security active, and is this the site with its setting?
	 *
	 * @return bool
	 */
	private static function is_here() {
		return is_main_site() && GuardNgin_Tools::active( GuardNgin_Watch::SECURITY );
	}

	/**
	 * The setting.
	 *
	 * @param mixed $all All settings.
	 * @return bool
	 */
	private static function value( $all ) {
		return is_array( $all ) && ! empty( $all[ self::NAME ] );
	}

	/**
	 * Page caches that save pages here. WP Rocket can be active while its cache does not work: then it is none.
	 *
	 * @return array Names.
	 */
	private static function caches() {
		return array_values( array_diff( GuardNgin_Tools::page_caches(), GuardNgin_Tools::rocket_works() ? array() : array( 'WP Rocket' ) ) );
	}

	/**
	 * The page cache that has the saved pages.
	 *
	 * @return string Name, empty = none, so nothing can have an old form key.
	 */
	public static function cache() {
		$all = self::caches();
		return $all ? $all[0] : '';
	}

	/**
	 * Can GuardNgin clear the page cache here? Only of WP Rocket, and only when there is no second one.
	 *
	 * @return bool
	 */
	public static function can_clear() {
		return array( 'WP Rocket' ) === self::caches() && function_exists( 'rocket_clean_domain' );
	}

	/**
	 * Does All-In-One Security add its part in this request?
	 *
	 * @return bool
	 */
	public static function works() {
		$filter = self::filter();
		return $filter && false !== has_filter( 'salt', $filter );
	}

	/**
	 * What All-In-One Security hangs on the login keys.
	 *
	 * @return callable|null
	 */
	private static function filter() {
		global $aio_wp_security;
		return is_object( $aio_wp_security ) && method_exists( $aio_wp_security, 'salt' ) ? array( $aio_wp_security, 'salt' ) : null;
	}

	/**
	 * Switch it off.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array ok, message, old and new for Undo, later = try it again another day.
	 */
	public static function off( $auto = false ) {
		// lane slow: in as many requests as the website needs, see GuardNgin_Steps. The timer goes on with it: a person is logged out by this.
		return GuardNgin_Htaccess::work(
			'aios-keys',
			static function () use ( $auto ) {
				$next = GuardNgin_Steps::step(
					'where',
					static function () use ( $auto ) {
						return ! self::is_on() ? 'off' : ( $auto && ! self::can_clear() ? 'cache' : (int) wp_next_scheduled( self::TIMER ) );
					}
				);
				if ( 'off' === $next ) {
					return array( 'ok' => true, 'message' => 'All-In-One Security does not add anything to the login keys any more. Nothing was changed.' );
				}
				if ( 'cache' === $next ) {
					return array( 'ok' => false, 'message' => 'GuardNgin cannot clear the page cache of this website, so nothing was changed.', 'later' => true );
				}
				// The same two questions as afterwards. Without an answer now, an answer then would say nothing.
				$seen = self::seen();
				$code = true === $seen ? self::home() : 200;
				if ( true !== $seen || 200 !== $code ) {
					return array( 'ok' => false, 'message' => 'GuardNgin could not test this on the website, so nothing was changed.', 'later' => true ) + ( null === $seen || ! $code ? array( 'unsure' => true ) : array() );
				}
				$not = GuardNgin_Steps::change(
					array( 'next' => $next ),
					array( 'on' => false ),
					static function () {
						GuardNgin_Watch::sign_again();
						self::set( false ) && self::settle();
					}
				);
				if ( $not ) {
					return array( 'ok' => false, 'message' => 'seldom' === $not ? GuardNgin_Htaccess::SELDOM : 'GuardNgin could not write down the old value, so nothing was changed.', 'later' => true );
				}
				if ( self::value( self::read() ) ) {
					return array( 'ok' => false, 'message' => 'All-In-One Security did not keep the new value.' );
				}
				return self::test( $next );
			}
		);
	}

	/** It is switched off: its timer goes, this request has the new keys, and no saved page has an old form key. */
	private static function settle() {
		wp_clear_scheduled_hook( self::TIMER );
		self::follow( false );
		self::clear();
	}

	/**
	 * PHP was killed after the setting was switched off: test it now.
	 *
	 * @param array $old  Next time of its timer.
	 * @param array $new  Not used.
	 * @param bool  $back The test breaks off every time: only switch it on again.
	 * @return array ok, message, old, new, later.
	 */
	public static function finish( $old, $new, $back ) {
		$next = (int) $old['next'];
		if ( ! self::is_here() ) {
			return array( 'ok' => true, 'message' => 'All-In-One Security is not active any more, so there was nothing to test. Its setting is off.', 'old' => $old, 'new' => $new );
		}
		if ( self::is_on() ) {
			return array( 'ok' => false, 'message' => 'The setting is on, as before.', 'later' => true );
		}
		if ( $back ) {
			return self::refuse( $next, 'The test broke off every time.' );
		}
		self::settle();
		return self::test( $next );
	}

	/**
	 * It is switched off. Does the website go on with it?
	 *
	 * @param int $next When its timer was due, 0 = it had none.
	 * @return array ok, message, old, new, later.
	 */
	private static function test( $next ) {
		$bad = self::bad();
		$bad = $bad && ! ( $bad['unsure'] && GuardNgin_Steps::is_on() ) ? self::bad() : $bad; // In a work a question without an answer was asked twice.
		if ( $bad ) {
			return self::refuse( $next, $bad['why'] ) + ( $bad['unsure'] ? array( 'later' => true, 'unsure' => true ) : array() );
		}
		return array( 'ok' => true, 'message' => 'All-In-One Security does not add anything to the login keys any more.' . self::cleared() . self::LOGIN, 'old' => array( 'next' => $next ), 'new' => array( 'on' => false ) );
	}

	/**
	 * Switch it on again, because the website does not go on with the change.
	 *
	 * @param int    $next When its timer was due, 0 = it had none.
	 * @param string $why  Reason.
	 * @return array ok, message.
	 */
	private static function refuse( $next, $why ) {
		$back = self::back( $next );
		self::clear();
		return array( 'ok' => false, 'message' => $why . ( $back ? ' So the setting is on again, as before.' : ' The setting could not be switched on again. Do this in All-In-One Security: WP Security > User Security > Salt.' ) );
	}

	/**
	 * For the next rounds: a request that ran at the same time as the change can have planned the timer once more.
	 */
	public static function look_again() {
		$off = GuardNgin_Fixes::off( 'aios-keys' );
		if ( $off && 'done' === $off['why'] && self::is_here() && ! self::is_on() && wp_next_scheduled( self::TIMER ) ) {
			wp_clear_scheduled_hook( self::TIMER );
		}
	}

	/**
	 * Undo: switch it on again.
	 *
	 * @param int $next When its timer was due, 0 = it had none.
	 * @return array ok, message.
	 */
	public static function on( $next ) {
		if ( ! self::is_here() ) {
			return array( 'ok' => false, 'message' => 'All-In-One Security is not active. Nothing was put back.' );
		}
		if ( self::is_on() ) {
			return array( 'ok' => false, 'message' => 'The setting is on again already. Nothing was put back.' );
		}
		if ( ! self::back( $next ) ) {
			return array( 'ok' => false, 'message' => 'All-In-One Security did not keep the old value.' );
		}
		return array( 'ok' => true, 'message' => 'The setting is on again, as before.' . self::cleared() . self::LOGIN );
	}

	/**
	 * The old state: the setting, its timer, and the keys of this request.
	 *
	 * @param int $next When its timer was due, 0 = it had none.
	 * @return bool
	 */
	private static function back( $next ) {
		if ( ! self::set( true ) ) {
			return false;
		}
		if ( $next ) {
			while ( $next <= time() ) {
				$next += WEEK_IN_SECONDS;
			}
			wp_schedule_event( $next, 'weekly', self::TIMER );
		}
		self::follow( true );
		return true;
	}

	/**
	 * Change this one setting. Not with the command of All-In-One Security: that plans the timer also when it switches off.
	 *
	 * @param bool $on New value.
	 * @return bool Did it stay?
	 */
	private static function set( $on ) {
		global $aio_wp_security;
		$all = self::read();
		if ( ! is_array( $all ) ) {
			return false;
		}
		$own = is_object( $aio_wp_security ) && isset( $aio_wp_security->configs ) && is_object( $aio_wp_security->configs ) ? $aio_wp_security->configs : null;
		if ( $own && method_exists( $own, 'load_config' ) && method_exists( $own, 'set_value' ) ) {
			// It saves all settings as it knows them, so first the ones of now.
			try {
				$own->load_config();
				$own->set_value( self::NAME, $on ? '1' : '', true );
			} catch ( Throwable $e ) {
				// Another plugin that hears of the change can stop with an error. What counts is what was saved.
				unset( $e );
			}
			if ( self::value( self::read() ) === $on ) {
				return true;
			}
		}
		$all[ self::NAME ] = $on ? '1' : '';
		try {
			update_option( self::OPTION, $all );
		} catch ( Throwable $e ) {
			unset( $e );
		}
		return self::value( self::read() ) === $on;
	}

	/**
	 * The settings from the database: another request may have saved one since this one started.
	 *
	 * @return mixed
	 */
	private static function read() {
		return GuardNgin_Lock::fresh( self::OPTION );
	}

	/**
	 * This request goes on with the keys that all others have from now on. Else a test of its own fails, and the change
	 * looks like another one.
	 *
	 * @param bool $on New value.
	 */
	private static function follow( $on ) {
		$filter = self::filter();
		if ( $filter ) {
			remove_filter( 'salt', $filter, 10 );
			$on && add_filter( 'salt', $filter, 10, 2 );
		}
	}

	/**
	 * Clear the page cache.
	 *
	 * @return bool
	 */
	private static function clear() {
		if ( ! self::can_clear() ) {
			return false;
		}
		try {
			GuardNgin_Fixes::rocket_pages();
		} catch ( Throwable $e ) {
			return false;
		}
		return true;
	}

	/**
	 * Clear it at the end, also after the test: a page that was being made during the change has an old form key.
	 *
	 * When this does not work, GuardNgin_Schedule::new_keys() sees new keys in the next request, and does it or tells a person.
	 *
	 * @return string What to say about it.
	 */
	private static function cleared() {
		if ( self::clear() ) {
			GuardNgin_Schedule::keys_known();
			return ' The page cache was cleared.';
		}
		$cache = self::cache();
		return $cache ? ' GuardNgin could not clear the page cache. Clear it now in ' . $cache . ', or the forms on saved pages do not work.' : '';
	}

	/**
	 * What is wrong after the change?
	 *
	 * @return array|null why, unsure = there was no clear answer. Null = all is well.
	 */
	private static function bad() {
		$seen = self::seen();
		if ( false !== $seen ) {
			return array( 'why' => $seen ? 'The website did not follow the change.' : 'After the change the website gave GuardNgin no answer.', 'unsure' => ! $seen );
		}
		$code = self::home();
		return 200 === $code ? null : array( 'why' => $code ? 'After the change the home page answers ' . $code . '.' : 'After the change the home page gave no answer.', 'unsure' => ! $code );
	}

	/**
	 * Does All-In-One Security add its part in a new request?
	 *
	 * @return bool|null Null = no answer.
	 */
	private static function seen() {
		$r = null;
		for ( $n = 0; $n < ( GuardNgin_Steps::is_on() ? 2 : 1 ) && ( ! $r || ! $r['code'] ); $n++ ) { // As in GuardNgin_Steps::ask().
			$r = GuardNgin_Steps::step(
				'keys',
				static function () {
					$is = call_user_func( array( GuardNgin_Runner::load( 'php' ), 'ask' ), GuardNgin_Pace::patience() );
					return array( 'code' => GuardNgin_Check_Php::$code, 'is' => isset( $is['login_keys'] ) ? (bool) $is['login_keys'] : null );
				},
				GuardNgin_Pace::need() + 1
			);
		}
		return $r['is'];
	}

	/**
	 * What does the home page answer? The number at the end: no cache may answer.
	 *
	 * @return int
	 */
	private static function home() {
		return GuardNgin_Steps::ask( add_query_arg( 'guardngin', wp_rand(), home_url( '/' ) ), null, array( 'redirection' => 1 ) )['code'];
	}
}
