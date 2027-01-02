<?php
/**
 * "I think this website was hacked": everybody is logged out, nobody can register, application passwords are off, and what
 * GuardNgin knows about the last days is written down. Nothing is deleted, because everything can be evidence.
 *
 * A login cookie works only together with its session in the database. So when all sessions have ended, an old cookie opens
 * nothing, and neither does a forged one. The keys of the cookies stay: a plugin that asks who is logged in before GuardNgin is
 * loaded would see other keys than the rest of the request, and nobody could open wp-admin any more. wp-config.php is not
 * touched either, see README.md.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-text.php';

/**
 * Class GuardNgin_Suspect
 */
class GuardNgin_Suspect {

	/**
	 * What was found at that moment: time, lists, and doors: name => old value and the one that closes it, until they are open
	 * again. first = time and lists of the first click, when both were open again before this one.
	 */
	const OPTION = 'guardngin_suspect';

	/** So many days back, and so many lines in one list. */
	const DAYS = 14;
	const MAX  = 40;

	/** The old logins are kept so many days, and a first list so long next to a new one. */
	const KEEP = 90;

	/** Everybody can be logged out again only after so many seconds: else nobody could work on the repair. */
	const AGAIN = 10 * MINUTE_IN_SECONDS;

	/** join 1.7.0: a change over several requests gets so many seconds to come to its end. This cannot wait for ever. */
	const ENDS = 30 * MINUTE_IN_SECONDS;

	/** @var bool join 1.7.0: the log-out of everybody stands in the Activity log already. */
	private static $said = false;

	/** The old versions of plugins are evidence too, but they need space. */
	const VERSIONS = 30;

	/** Names of the lists. */
	const LISTS = array(
		'files'   => 'Files',
		'users'   => 'Administrators',
		'plugins' => 'Plugins and updates',
		'timers'  => 'Scheduled jobs',
		'scripts' => 'Scripts in the database',
		'apps'    => 'Application passwords',
		'other'   => 'Settings and other things',
	);

	/**
	 * Since when is the website locked in this way?
	 *
	 * @return int 0 = it is not.
	 */
	public static function since() {
		return (int) GuardNgin_Calm::value( GuardNgin_Calm::APPS );
	}

	/**
	 * The settings that let somebody register, only the ones that are open now.
	 *
	 * @return array Name => value that closes it. A name with "network:" in front is one of the network.
	 */
	private static function doors() {
		$out = array();
		if ( is_multisite() ) {
			if ( ! in_array( get_site_option( 'registration' ), array( 'none', false, '' ), true ) ) {
				$out['network:registration'] = 'none';
			}
		} elseif ( get_option( 'users_can_register' ) ) {
			$out['users_can_register'] = '0';
		}
		if ( 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) ) {
			$out['woocommerce_enable_myaccount_registration'] = 'no';
		}
		return $out;
	}

	/**
	 * Read or write one of them.
	 *
	 * @param string $name  Name in doors().
	 * @param mixed  $value New value, null = only read.
	 * @return mixed
	 */
	private static function door( $name, $value = null ) {
		$net  = 0 === strpos( $name, 'network:' );
		$name = $net ? substr( $name, 8 ) : $name;
		if ( null !== $value ) {
			$net ? update_site_option( $name, $value ) : update_option( $name, $value );
		}
		return $net ? get_site_option( $name ) : get_option( $name );
	}

	/**
	 * What was written down.
	 *
	 * @return array|null time, lists, doors.
	 */
	public static function kept() {
		$kept = get_option( self::OPTION );
		return is_array( $kept ) && isset( $kept['time'], $kept['lists'] ) && is_array( $kept['lists'] ) ? $kept + array( 'doors' => array() ) : null;
	}

	/**
	 * Can somebody still get an account with an order? That stays as it is: without it orders can fail.
	 *
	 * @return bool
	 */
	public static function by_order() {
		return class_exists( 'WooCommerce', false ) && ( 'yes' === get_option( 'woocommerce_enable_signup_and_login_from_checkout' ) || 'yes' === get_option( 'woocommerce_enable_delayed_account_creation' ) );
	}

	/**
	 * join 1.7.0: must it wait for a change that is half done? That change tests the website and would take the closed registration for its own
	 * fault. And after a break-in people make new security keys: then GuardNgin does not believe its own note about the change any more, and
	 * nobody would bring it to its end.
	 *
	 * @return string What is going on, as a sentence. Empty = it can start.
	 */
	public static function waits() {
		if ( '' !== GuardNgin_Steps::going() ) {
			return 'GuardNgin is still testing another change.'; // Half an hour at most, see GuardNgin_Steps::OLD.
		}
		$work = GuardNgin_Standard::half_done();
		return '' !== $work && GuardNgin_Standard::since() > time() - self::ENDS ? $work : '';
	}

	/**
	 * join 1.7.0: a line in the Activity log.
	 *
	 * @param string $act What was done.
	 * @param bool   $now Write it at once.
	 */
	private static function note( $act, $now = false ) {
		GuardNgin_Activity::did( $act, '', '', '', get_current_user_id(), defined( 'WP_CLI' ) && WP_CLI && ! wp_doing_cron() ? 'cli' : 'self', $now );
	}

	/** join 1.7.0: an update that is only being prepared is forgotten. The next night, or a click, begins it again. */
	private static function no_update() {
		if ( GuardNgin_Way_Home::is_updating() ) {
			GuardNgin_Way_Home::load();
			GuardNgin_Update::forget();
		}
	}

	/**
	 * Do it. First the old values are noted: from then on it goes on until the end, also when PHP is killed.
	 *
	 * @return array ok, message, old, new.
	 */
	public static function lock() {
		self::no_update();
		$again = self::since();
		$new   = array( 'since' => $again ? $again : time(), 'doors' => self::doors(), 'again' => (bool) $again, 'click' => wp_generate_password( 12, false ) );
		$old   = array( 'doors' => array() );
		foreach ( array_keys( $new['doors'] ) as $name ) {
			$old['doors'][ $name ] = self::door( $name );
		}
		if ( ! GuardNgin_Fixes::note( $old, $new ) ) {
			return array( 'ok' => false, 'message' => 'GuardNgin could not write down the old values, so registration and application passwords stay as they were. Ask the hosting company whether the database is full, and try again.' );
		}
		return self::finish( $old, $new, false );
	}

	/**
	 * End all logins, write the list, close the doors. Also when PHP was killed in the middle of it: it only goes on, never back.
	 * The logins end every time, because nobody knows how far the request before came.
	 *
	 * @param array $old  Old values.
	 * @param array $new  See lock().
	 * @param bool  $back Not used: an open door is no better state here.
	 * @return array ok, message, old, new.
	 */
	public static function finish( $old, $new, $back = false ) {
		unset( $back );
		global $wpdb;
		$left = self::end_logins() ? array() : array( 'not every login could be ended' );
		// The old values are noted, so from here on it comes to its end.
		$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->usermeta SET meta_key = %s WHERE meta_key = %s", GuardNgin_Calm::OLD, GuardNgin_Calm::ENDED ) );
		$same = false;
		$list = self::write_down( $old, $new, $same );
		if ( ! $list ) {
			$left[] = 'the list of changes could not be saved';
		}
		foreach ( $new['doors'] as $name => $value ) {
			// Not without the list: the old value is in it, for "Open both again".
			if ( ! $list || (string) self::door( $name, $value ) !== (string) $value ) {
				$left[] = 'registration is still open';
			}
		}
		is_multisite() ? update_site_option( GuardNgin_Calm::APPS, $new['since'] ) : update_option( GuardNgin_Calm::APPS, $new['since'], true );
		if ( ! self::since() ) {
			$left[] = 'application passwords still work';
		}
		if ( $left ) {
			return array( 'ok' => false, 'message' => 'Not everything worked: ' . implode( ', ', array_unique( $left ) ) . '. The rest is done. Ask the hosting company whether the database is full, and try again.' );
		}
		$new['again'] || self::note( 'locked' ); // join 1.7.0
		$n    = array_sum( array_map( 'count', $list['lists'] ) );
		$say  = 'Everybody is logged out. Registration and application passwords are off.' . ( self::by_order() ? ' A customer of the shop can still get an account with an order.' : '' );
		$say .= $same ? ' The list of changes stays as it was.' : ' GuardNgin wrote down ' . $n . ( 1 === $n ? ' change' : ' changes' ) . ' of the last ' . self::DAYS . ' days. Nothing was deleted.';
		$say .= ' Every administrator needs a new password now: somebody who knows an old one can log in again.';
		// A second click has nothing of its own to take back.
		return array( 'ok' => true, 'message' => $say ) + ( $new['again'] ? array() : array( 'old' => $old, 'new' => array( 'since' => $new['since'], 'doors' => $new['doors'] ) ) );
	}

	/**
	 * Save the list. The one of the first click is the evidence: nothing is ever written over it, nor over the old values.
	 *
	 * @param array $old  Old values.
	 * @param array $new  See lock().
	 * @param bool  $same Was there a list for this already?
	 * @return array|null Null = it could not be saved.
	 */
	private static function write_down( $old, $new, &$same ) {
		$was  = self::kept();
		$mine = isset( $was['click'] ) && $was['click'] === $new['click']; // From this click, before PHP was killed.
		$same = $was && ( $mine || $new['again'] || ( $was['doors'] && $was['time'] > time() - DAY_IN_SECONDS ) );
		$list = $same ? $was : array( 'time' => time(), 'click' => $new['click'], 'lists' => self::lists(), 'doors' => array() );
		if ( ! $same && $was ) {
			$first = isset( $was['first']['time'], $was['first']['lists'] ) ? $was['first'] : array( 'time' => $was['time'], 'lists' => $was['lists'] );
			if ( $first['time'] > time() - self::KEEP * DAY_IN_SECONDS ) {
				$list['first'] = $first;
			}
		}
		foreach ( $new['doors'] as $name => $value ) {
			$list['doors'][ $name ] = array( $old['doors'][ $name ], $value );
		}
		update_option( self::OPTION, $list, false );
		$same = $same && ! $mine;
		return GuardNgin_Lock::fresh( self::OPTION ) === $list ? $list : null;
	}

	/**
	 * Is there a login that began before this moment?
	 *
	 * @param int $time When.
	 * @return bool
	 */
	private static function has_logins( $time ) {
		global $wpdb;
		foreach ( (array) $wpdb->get_col( "SELECT meta_value FROM $wpdb->usermeta WHERE meta_key = 'session_tokens'" ) as $text ) {
			$all = @unserialize( $text, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.PHP.NoSilencedErrors -- this is how WordPress saves it.
			foreach ( is_array( $all ) ? $all : array() as $one ) {
				if ( ! isset( $one['login'] ) || $one['login'] < $time ) {
					return true;
				}
			}
		}
		return (bool) $wpdb->last_error;
	}

	/**
	 * End all logins. What WordPress knew about them, such as the time and the address, stays in the database under another name.
	 * One command to the database does it for everybody, so it is done or not, also when PHP is killed.
	 *
	 * @return bool
	 */
	public static function end_logins() {
		global $wpdb;
		$time = time();
		$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->usermeta SET meta_key = %s WHERE meta_key = 'session_tokens'", GuardNgin_Calm::ENDED ) );
		// A cache of the hosting company still knows them. Also the ones from a request that was killed right here.
		$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM $wpdb->usermeta WHERE meta_key IN (%s, %s)", GuardNgin_Calm::ENDED, GuardNgin_Calm::OLD ) );
		foreach ( array_chunk( array_map( 'intval', $ids ), 1000 ) as $some ) {
			wp_cache_delete_multiple( $some, 'user_meta' );
		}
		wp_clear_scheduled_hook( GuardNgin_Calm::OLD );
		wp_schedule_single_event( time() + self::KEEP * DAY_IN_SECONDS, GuardNgin_Calm::OLD );
		// A plugin can keep the logins in another place.
		WP_Session_Tokens::destroy_all_for_all_users();
		if ( ! self::$said ) { // join 1.7.0: one click comes here twice.
			self::$said = true;
			self::note( 'logout-all', true );
		}
		return ! self::has_logins( $time );
	}

	/**
	 * How long until everybody can be logged out again? Only a second time: the first click never waits, nor the one after a click that did not
	 * finish or did not work.
	 *
	 * @return int Seconds, 0 = now.
	 */
	public static function rests() {
		foreach ( array_reverse( GuardNgin_Fix_Log::log() ) as $l ) {
			if ( 'suspect' === $l['fix'] ) {
				if ( ! $l['ok'] ) {
					return 0;
				}
				break;
			}
		}
		$last = (int) wp_next_scheduled( GuardNgin_Calm::OLD ) - self::KEEP * DAY_IN_SECONDS; // end_logins() plans this timer, each time anew.
		return self::since() && ! self::unfinished() ? min( self::AGAIN, max( 0, $last + self::AGAIN - time() ) ) : 0;
	}

	/**
	 * Did the last click end the logins, and nothing more? Then PHP was killed before the old values were noted, and no timer
	 * goes on with it.
	 *
	 * @return bool
	 */
	public static function unfinished() {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT umeta_id FROM $wpdb->usermeta WHERE meta_key = %s LIMIT 1", GuardNgin_Calm::ENDED ) );
	}

	/**
	 * Undo: registration and application passwords as before. The logins stay ended.
	 *
	 * @param array $old Old values.
	 * @param array $new New values.
	 * @return array ok, message.
	 */
	public static function open( $old, $new ) {
		$kept  = self::kept();
		$doors = $kept ? $kept['doors'] : array();
		foreach ( $new['doors'] as $name => $value ) {
			$doors += array( $name => array( $old['doors'][ $name ], $value ) );
		}
		foreach ( $doors as $name => $one ) {
			// Not when a person has changed it since then.
			if ( (string) self::door( $name ) === (string) $one[1] && (string) self::door( $name, $one[0] ) !== (string) $one[0] ) {
				return array( 'ok' => false, 'message' => 'WordPress could not save this, so registration is still off. Try again.' );
			}
		}
		is_multisite() ? delete_site_option( GuardNgin_Calm::APPS ) : delete_option( GuardNgin_Calm::APPS );
		if ( self::since() ) {
			return array( 'ok' => false, 'message' => 'WordPress could not save this, so application passwords are still off. Try again.' );
		}
		if ( $kept ) {
			update_option( self::OPTION, array( 'doors' => array() ) + $kept, false );
		}
		self::note( 'unlocked' ); // join 1.7.0
		return array( 'ok' => true, 'message' => ( $doors ? 'Registration is open again, and application' : 'Application' ) . ' passwords work again. The logins that ended stay ended.' );
	}

	/**
	 * The button for it on the page. It works also when the line in History is gone, or says that not everything worked.
	 *
	 * @return array ok, message.
	 */
	public static function reopen() {
		foreach ( array_reverse( GuardNgin_Fix_Log::log() ) as $l ) {
			if ( 'suspect' === $l['fix'] && $l['ok'] && ! $l['undone'] && null !== $l['new'] ) {
				return GuardNgin_Fixes::undo( $l['key'] );
			}
		}
		$r = self::open( array(), array( 'doors' => array() ) );
		if ( $r['ok'] ) {
			GuardNgin_Events::add( 'fix', 'suspect', 'info', 'Taken back: ' . GuardNgin_Fixes::all()['suspect']['title'], array( 'by' => wp_get_current_user()->user_login ) );
		}
		return $r;
	}

	/**
	 * Step: while the website is locked in this way.
	 *
	 * @return array Items.
	 */
	public static function suspect() {
		$list = self::kept();
		if ( ! wp_next_scheduled( GuardNgin_Calm::OLD ) && ! GuardNgin_Site::readonly() && ( $list || self::unfinished() ) ) {
			// GuardNgin was off in between, and its timers went with it. Or PHP was killed before the timer was set.
			wp_schedule_single_event( max( time() + 60, ( $list ? $list['time'] : time() ) + self::KEEP * DAY_IN_SECONDS ), GuardNgin_Calm::OLD );
		}
		$since = self::since();
		if ( ! $since ) {
			return array();
		}
		return array( GuardNgin_Tools::item( 'security-suspect', 'ask', 'Somebody reported a break-in on ' . wp_date( 'j F', $since ), 'Registration and application passwords are off since then. The page Emergency has the list of changes and the next steps. When the website is clean, open both again there.' ) );
	}

	/**
	 * What GuardNgin knows about the last days. Its own work is left out.
	 *
	 * @return array List => lines, each a time (0 = not known) and a text.
	 */
	private static function lists() {
		$out = array_fill_keys( array_keys( self::LISTS ), array() );
		$add = static function ( $list, $time, $text ) use ( &$out ) {
			if ( count( $out[ $list ] ) < self::MAX && ! in_array( $text, array_column( $out[ $list ], 1 ), true ) ) {
				$out[ $list ][] = array( (int) $time, GuardNgin_Text::short( $text ) );
			}
		};
		$to = array( 'file' => 'files', 'user' => 'users', 'login' => 'users', 'plugin' => 'plugins', 'update' => 'plugins' );
		foreach ( GuardNgin_Events::all( time() - self::DAYS * DAY_IN_SECONDS, 0 ) as $e ) {
			if ( in_array( $e['type'], array( 'fix', 'solved' ), true ) || ! empty( $e['data']['own'] ) ) {
				continue;
			}
			$more = GuardNgin_Events::more( $e );
			if ( isset( $to[ $e['type'] ] ) || 0 === strpos( $e['id'], 'watch-' ) ) {
				$add( isset( $to[ $e['type'] ] ) ? $to[ $e['type'] ] : 'other', $e['time'], $e['title'] . ( $more ? ': ' . $more : '' ) );
			}
		}
		foreach ( self::new_admins() as $one ) {
			$add( 'users', $one[0], $one[1] );
		}
		// join 1.7.0: what the home page is asked for are settings, such as missing headers, and no scripts.
		$steps = array( 'timers' => 'timers', 'database' => 'scripts', 'home_page' => 'other', 'users' => 'users', 'hidden' => 'users', 'picture' => 'other', 'google' => 'other', 'sitemap' => 'other' );
		foreach ( array_intersect_key( GuardNgin_Results::results(), array( 'hacked' => 1, 'files' => 1, 'security' => 1 ) ) as $module => $r ) {
			foreach ( $r['items'] as $i ) {
				$step = isset( $i['step'] ) ? $i['step'] : '';
				if ( ! in_array( $i['status'], array( 'ask', 'fix' ), true ) || ( 'security' === $module && ! in_array( $step, array( 'users', 'hidden', 'home_page', 'loaders' ), true ) ) ) {
					continue;
				}
				$add( isset( $steps[ $step ] ) ? $steps[ $step ] : 'files', isset( $i['time'] ) ? $i['time'] : $r['time'], $i['title'] . ( $i['detail'] ? '. ' . $i['detail'] : '' ) );
			}
		}
		foreach ( self::apps() as $one ) {
			$add( 'apps', $one[0], $one[1] );
		}
		return $out;
	}

	/**
	 * Administrators whose account is new, straight from the database: a hack can hide a user in wp-admin.
	 *
	 * @return array Time, text.
	 */
	private static function new_admins() {
		global $wpdb;
		$out  = array();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT u.user_login, u.user_registered FROM $wpdb->users u JOIN $wpdb->usermeta m ON m.user_id = u.ID AND m.meta_key = %s WHERE u.user_registered > %s AND m.meta_value LIKE %s ORDER BY u.user_registered DESC LIMIT " . self::MAX, $wpdb->get_blog_prefix() . 'capabilities', gmdate( 'Y-m-d H:i:s', time() - self::DAYS * DAY_IN_SECONDS ), '%administrator%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- a number.
		foreach ( (array) $rows as $r ) {
			$out[] = array( strtotime( $r->user_registered . ' UTC' ), 'New account of an administrator: ' . $r->user_login );
		}
		return $out;
	}

	/**
	 * Application passwords: who has one, and for what. Never the password, nor its sum.
	 *
	 * @return array Time, text.
	 */
	private static function apps() {
		global $wpdb;
		$out  = array();
		$rows = $wpdb->get_results( "SELECT u.user_login, m.meta_value FROM $wpdb->usermeta m JOIN $wpdb->users u ON u.ID = m.user_id WHERE m.meta_key = '_application_passwords' LIMIT 500" );
		foreach ( (array) $rows as $r ) {
			$all = @unserialize( $r->meta_value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.PHP.NoSilencedErrors -- this is how WordPress saves it.
			foreach ( is_array( $all ) ? $all : array() as $one ) {
				if ( is_array( $one ) ) {
					$out[] = array( isset( $one['created'] ) ? (int) $one['created'] : 0, $r->user_login . ', for "' . ( isset( $one['name'] ) && is_string( $one['name'] ) ? $one['name'] : '' ) . '", ' . ( empty( $one['last_used'] ) ? 'never used' : 'last used on ' . wp_date( 'Y-m-d', (int) $one['last_used'] ) ) );
				}
			}
		}
		return $out;
	}
}
