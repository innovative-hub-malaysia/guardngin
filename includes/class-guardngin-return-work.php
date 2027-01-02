<?php
/**
 * Bring a standard plugin back that somebody deleted or switched off. See GuardNgin_Return for the rule.
 *
 * The installation, its tests and its way back are the ones of GuardNgin_Standard_Install and GuardNgin_Vault_Install, and the settings go
 * through GuardNgin_Standard. Here is only when, whether, and what comes after it. Every part writes down what comes next before it begins,
 * so the timer goes on with it when PHP is killed.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-return.php';

/**
 * Class GuardNgin_Return_Work
 */
class GuardNgin_Return_Work {

	/** So often GuardNgin tries to install it. Then it is for the team. */
	const TRIES = 3;

	/** So often one part after that is tried. */
	const PARTS = 2;

	/** So many days the page says that it is back. */
	const DAYS = 7;

	/** What comes after a plugin is on again. Nobody set anything for Form Vault. */
	const TODO = array(
		'aios'    => array( 'login', 'settings', 'firewall', 'standard' ),
		'updraft' => array( 'list', 'settings', 'standard' ),
		'vault'   => array(),
		'rocket'  => array( 'lists', 'home', 'settings', 'standard' ),
	);

	/** Steps of the checks with the points of these plugins. */
	const STEPS = array(
		'aios'    => 'security:aios',
		'updraft' => 'backup',
		'vault'   => 'vault:here',
		'rocket'  => 'cache:plugin,others',
	);

	/** Names, and what a website misses without them. */
	const SAY = array(
		'aios'    => array( 'All-In-One Security', 'It stops robots that guess passwords, and it closes the usual ways into a website.' ),
		'updraft' => array( 'UpdraftPlus', 'Without it nobody makes a copy of the website, and nothing can be brought back.' ),
		'vault'   => array( 'Form Vault', 'When an email gets lost, the enquiry is lost too. Form Vault keeps a copy on this website.' ),
		'rocket'  => array( 'WP Rocket', 'Without it the website makes every page new for every visitor, so it is slower.' ),
	);

	// ---------------------------------------------------------------- The timer.

	/**
	 * One piece of work. The caller has the lock.
	 */
	public static function go_on() {
		foreach ( array_keys( GuardNgin_Return::PLUGINS ) as $id ) {
			if ( self::one( $id ) ) {
				return;
			}
		}
	}

	/**
	 * When must the timer come again?
	 *
	 * @return int Seconds, 0 = there is nothing to do.
	 */
	public static function next() {
		$in   = array();
		$wait = null;
		foreach ( array_keys( GuardNgin_Return::PLUGINS ) as $id ) {
			$s    = GuardNgin_Return::state( $id );
			$came = $s['gone'] && $s['work'] && self::find( $id )['on'];
			if ( ! ( $s['gone'] ? $came || ( $s['due'] && '' === self::against( $id, $s ) ) : $s['todo'] ) ) {
				continue;
			}
			$wait = null === $wait ? self::waits() : $wait;
			$soon = ! $s['gone'] && ! self::is_ready( $id ) ? HOUR_IN_SECONDS : GuardNgin_Schedule::BREATH;
			$in[] = max( $s['gone'] && ! $came ? $s['due'] - time() : 0, $wait ? 5 * MINUTE_IN_SECONDS : $soon );
		}
		return $in ? min( $in ) : 0;
	}

	/**
	 * Go on with one plugin.
	 *
	 * @param string $id Id.
	 * @return bool Something was done. Then the rest waits for the next request.
	 */
	private static function one( $id ) {
		$s = GuardNgin_Return::state( $id );
		if ( ! $s['gone'] && ! $s['todo'] ) {
			return false;
		}
		self::forget( $id );
		$now = self::find( $id );
		if ( ! $s['gone'] ) {
			if ( ! $now['on'] ) {
				self::in_trial() || GuardNgin_Return::save( $id, array( 'todo' => array(), 'tries' => 0, 'work' => 0 ) );
				return false;
			}
			if ( ! self::is_ready( $id ) ) {
				// WP Rocket can need a visit of a person on its page first. Not for ever.
				$s['back'] > time() - self::DAYS * DAY_IN_SECONDS || GuardNgin_Return::save( $id, array( 'todo' => array(), 'tries' => 0 ) );
				return false;
			}
			return ! self::waits() && self::set_up( $id, $s );
		}
		if ( $now['on'] ) {
			if ( self::in_trial() ) {
				return false; // PHP was killed before the look at the pages. It is switched off again, or the other request goes on.
			}
			$s['work'] || GuardNgin_Return::came( $id );
			if ( GuardNgin_Return::state( $id )['work'] ) {
				// Without an own list of what is left to do a person has installed it.
				$s['todo'] || self::begin( $id );
				self::back( $id, ! $s['todo'] );
			}
			self::refresh( $id );
			return true;
		}
		$was = $s['how'];
		$s   = self::look( $id, $s, $now );
		if ( ! $s['shown'] || $was !== $s['how'] ) {
			GuardNgin_Return::save( $id, array( 'shown' => 1 ) );
			self::refresh( $id );
		}
		if ( ! $s['due'] || $s['due'] > time() || self::waits() || '' !== self::against( $id, $s ) ) {
			return false;
		}
		$n = $s['fails'] + 1;
		// Before the work: PHP can die in it, and then this was a try.
		GuardNgin_Return::save( $id, array( 'fails' => $n, 'due' => time() + ( 1 === $n ? HOUR_IN_SECONDS : DAY_IN_SECONDS ) ) );
		if ( $n > self::TRIES ) {
			self::failed( $id );
		} else {
			$r = GuardNgin_Fixes::apply( self::fix( $id ), 'automatic' );
			$r['ok'] || self::failed( $id, $n >= self::TRIES );
		}
		self::refresh( $id );
		return true;
	}

	/**
	 * Is it deleted, or only switched off? Asked every time: the files can go or come back without a word.
	 *
	 * @param string $id  Id.
	 * @param array  $s   See GuardNgin_Return::state().
	 * @param array  $now See find().
	 * @return array The state as it is now.
	 */
	private static function look( $id, $s, $now ) {
		$how = $now['there'] ? 'off' : ( $now['blind'] ? $s['how'] : 'deleted' );
		$new = array( 'how' => $how );
		if ( $how === $s['how'] || ( 'off' === $how && $s['fails'] ) ) {
			return $s; // After a try of GuardNgin they are its own files.
		}
		if ( 'off' === $how && $s['due'] ) {
			$new['due'] = max( $s['due'], $s['gone'] + GuardNgin_Return::LATER ); // Somebody has put the files back. This person may still be at it.
		}
		GuardNgin_Return::save( $id, $new );
		return $new + $s;
	}

	/**
	 * The action that installs it or switches it on.
	 *
	 * @param string $id Id.
	 * @return string
	 */
	private static function fix( $id ) {
		$own = array( 'vault' => 'vault-install', 'rocket' => GuardNgin_Cache_Swap::ON );
		return isset( $own[ $id ] ) ? $own[ $id ] : GuardNgin_Standard::FIX . $id . '-install';
	}

	/**
	 * The action that leaves it off.
	 *
	 * @param string $id Id.
	 * @return string
	 */
	public static function no( $id ) {
		return 'vault' === $id ? 'vault-leave' : GuardNgin_Standard::FIX . $id . '-leave';
	}

	/**
	 * Is it there?
	 *
	 * @param string $id Id.
	 * @return array there, on, blind (nobody knows).
	 */
	private static function find( $id ) {
		if ( 'rocket' === $id ) {
			return GuardNgin_Sight::aside(
				static function () {
					$file  = WP_PLUGIN_DIR . '/' . GuardNgin_Cache_Others::ROCKET;
					$there = GuardNgin_Sight::is_file( $file );
					return array( 'there' => $there, 'on' => GuardNgin_Tools::active( GuardNgin_Cache_Others::ROCKET ), 'blind' => ! $there && ! GuardNgin_Sight::gone( $file ) );
				}
			);
		}
		if ( 'vault' !== $id ) {
			return GuardNgin_Standard_Install::find( $id );
		}
		$is = GuardNgin_Vault_Install::find();
		return array( 'there' => '' !== $is['file'] ) + $is;
	}

	/**
	 * It is in the list of WordPress, and its files are gone: take it out, or WordPress calls it active.
	 *
	 * @param string $id Id.
	 */
	private static function forget( $id ) {
		foreach ( array_filter( (array) get_option( 'active_plugins', array() ), 'is_string' ) as $file ) {
			if ( GuardNgin_Return::id( $file ) === $id && GuardNgin_Sight::gone( WP_PLUGIN_DIR . '/' . $file ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				GuardNgin_Watch::turns( $file, false ); // join 160: no hook says it.
				GuardNgin_Plugin_List::change(
					static function () use ( $file ) {
						deactivate_plugins( $file, true );
					}
				);
			}
		}
	}

	/**
	 * Can its settings be read and written in this request?
	 *
	 * @param string $id Id.
	 * @return bool
	 */
	private static function is_ready( $id ) {
		$class = GuardNgin_Standard::profile( $id );
		return ! $class || '' === $class::ready();
	}

	/**
	 * Has GuardNgin switched on a plugin, and not looked at the pages yet?
	 *
	 * @return bool
	 */
	private static function in_trial() {
		return GuardNgin_Cache_Swap::is_open() || GuardNgin_Security_Swap::is_open() || GuardNgin_Lock::fresh( GuardNgin_Standard_Timer::TRIAL ) || GuardNgin_Vault::state( 'trial' );
	}

	/**
	 * Is something else at work that changes this website? An update, the change from one plugin to another, or a change of GuardNgin that
	 * is being tested.
	 *
	 * @return bool
	 */
	private static function waits() {
		foreach ( array( 'core_updater.lock', 'auto_updater.lock' ) as $name ) {
			if ( (int) GuardNgin_Lock::fresh( $name ) > time() - HOUR_IN_SECONDS ) {
				return true;
			}
		}
		// As WordPress: an old file means nothing.
		if ( GuardNgin_Sight::there( ABSPATH . '.maintenance' ) && (int) GuardNgin_Sight::ask( 'filemtime', ABSPATH . '.maintenance' ) > time() - 10 * MINUTE_IN_SECONDS ) {
			return true;
		}
		$move = get_option( 'guardngin_redirect_move' );
		return self::in_trial() || '' !== GuardNgin_Standard::at_work() || '' !== GuardNgin_Steps::going() || GuardNgin_Vault::state( 'import' ) || GuardNgin_Clean::is_on() || GuardNgin_Way_Home::is_updating() /* join 160 */ || ( isset( $move['phase'] ) && in_array( $move['phase'], array( 'copy', 'test' ), true ) );
	}

	/**
	 * Why does GuardNgin not bring it back by itself?
	 *
	 * @param string $id Id.
	 * @param array  $s  See GuardNgin_Return::state().
	 * @return string leave, asked, failed, missing (GuardNgin cannot install this one), paid, unsure (nobody knows if it was the paid one), closed
	 *                (files cannot be changed here), other (another plugin does the same work, or could, or there is no form), cannot (see
	 *                GuardNgin_Cache_Swap::no()), old (away for too long). Empty = it does.
	 */
	private static function against( $id, $s ) {
		if ( ! $s['leave'] && 'deleted' === $s['how'] && ( $s['paid'] || 'rocket' === $id ) ) {
			return 'rocket' === $id ? 'missing' : 'paid'; // Also the second time: no button can bring it back.
		}
		foreach ( array( 'leave', 'asked', 'failed' ) as $why ) {
			if ( $s[ $why ] ) {
				return $why;
			}
		}
		if ( 'updraft' === $id && 'deleted' === $s['how'] && null === $s['paid'] ) {
			return 'unsure';
		}
		if ( '' !== GuardNgin_Standard_Install::closed( '' ) ) {
			return 'closed';
		}
		$forms = 'vault' === $id ? GuardNgin_Vault_Work::forms() : array();
		if ( 'vault' === $id ) {
			$other = ! $forms['cf7'] && ! $forms['divi']; // Without a form there is nothing to keep.
		} else {
			$other = 'rocket' === $id ? GuardNgin_Cache_Others::active() : ! GuardNgin_Standard_Install::alone( $id );
		}
		if ( $other ) {
			return 'other';
		}
		if ( 'rocket' === $id && GuardNgin_Cache_Swap::no( array() ) ) {
			return 'cannot';
		}
		return $s['gone'] < time() - GuardNgin_Return::OLD ? 'old' : '';
	}

	// ---------------------------------------------------------------- From the installation.

	/**
	 * GuardNgin switches it on in the next moment. What comes after that is written down now: PHP can be killed as soon as it is on.
	 *
	 * @param string $id Id.
	 */
	public static function begin( $id ) {
		// Also one that went before GuardNgin remembered this, when its settings are known.
		if ( GuardNgin_Return::state( $id )['gone'] || ( 'vault' !== $id && GuardNgin_Standard::state( $id )['seen'] ) ) {
			GuardNgin_Return::save( $id, array( 'work' => time(), 'todo' => self::TODO[ $id ], 'tries' => 0 ) );
		}
	}

	/**
	 * It is on, and the website works.
	 *
	 * @param string $id   Id.
	 * @param bool   $hand A person has installed it, so GuardNgin made no test.
	 * @return bool Was it here before? Then somebody may have chosen its settings.
	 */
	public static function back( $id, $hand = false ) {
		$s = GuardNgin_Return::state( $id );
		if ( ! $s['work'] ) {
			$s['gone'] || GuardNgin_Return::save( $id, array( 'on' => time() ) );
			return (bool) $s['gone']; // Then somebody took it away again in this moment, see GuardNgin_Return::note().
		}
		$times = array();
		foreach ( $s['times'] as $time ) {
			$time > time() - GuardNgin_Return::TWICE && $times[] = $time;
		}
		if ( ! $hand ) {
			$times[] = time();
		}
		GuardNgin_Return::save( $id, array( 'on' => time(), 'back' => time(), 'note' => $hand ? 'hand' : '', 'times' => $times ) + GuardNgin_Return::FREE );
		$who = $s['by'] ? get_userdata( $s['by'] ) : false;
		$how = 'deleted' === $s['how'] ? 'deleted' : 'switched off';
		$say = $s['gone'] ? 'It was ' . $how . ' on ' . wp_date( 'j F Y, H:i', $s['gone'] ) . ( $who ? ' by ' . $who->user_login : '' ) . '. ' : '';
		$say .= $hand ? 'Somebody installed it again, and GuardNgin sets it up as it was.' : 'The website works as before.';
		// The title leaves the website, this text stays here: nobody should look for the door of this website.
		$say .= 'aios' === $id ? ' ' . self::door( self::address() ) : '';
		GuardNgin_Events::add( 'plugin', 'return-' . $id, 'info', self::SAY[ $id ][0] . ' is back', array( 'what' => $say ) );
		GuardNgin_Return::soon();
		return true;
	}

	/**
	 * It is off again.
	 *
	 * @param string $id    Id.
	 * @param bool   $broke The website was not as before, or there were too many tries: no more by itself.
	 */
	public static function failed( $id, $broke = true ) {
		$gone = GuardNgin_Return::state( $id )['gone'];
		GuardNgin_Return::save( $id, array( 'work' => 0, 'todo' => array() ) + ( $broke && $gone ? array( 'failed' => 1, 'due' => 0 ) : array() ) );
	}

	/**
	 * A person took the installation back. That is no mistake.
	 *
	 * @param string $id Id.
	 */
	public static function undone( $id ) {
		GuardNgin_Return::save( $id, array( 'gone' => time(), 'how' => 'off', 'asked' => 2, 'on' => 0, 'todo' => array(), 'back' => 0 ) + GuardNgin_Return::FREE );
	}

	/**
	 * The login address that All-In-One Security makes as soon as it is on again, because its settings are still there.
	 *
	 * @return string The last part of it. Empty = the one of WordPress.
	 */
	public static function address() {
		GuardNgin_Standard::profile( 'aios' ); // join 160: it loads the class.
		$all = GuardNgin_Lock::fresh( GuardNgin_Standard_Aios::OPTION );
		return ! empty( $all['aiowps_enable_rename_login_page'] ) && ! empty( $all['aiowps_login_page_slug'] ) ? (string) $all['aiowps_login_page_slug'] : '';
	}

	/**
	 * Where people log in now, as a sentence for History.
	 *
	 * @param string $slug See address().
	 * @return string
	 */
	private static function door( $slug ) {
		$class = GuardNgin_Standard::profile( 'login' );
		return 'The login page is at ' . ( '' === $slug ? untrailingslashit( (string) get_option( 'siteurl' ) ) . '/wp-login.php' : $class::url( $slug ) );
	}

	// ---------------------------------------------------------------- After it is on again.

	/**
	 * Do the next part of what comes after it.
	 *
	 * @param string $id Id.
	 * @param array  $s  See GuardNgin_Return::state().
	 * @return bool
	 */
	private static function set_up( $id, $s ) {
		$todo = array_values( $s['todo'] );
		$part = array_shift( $todo );
		$n    = $s['tries'] + 1;
		GuardNgin_Return::save( $id, array( 'tries' => $n ) );
		$last = $n >= self::PARTS;
		$does = array(
			'login'    => static function () use ( $s, $last ) {
				return self::login( $s, $last );
			},
			'list'     => array( __CLASS__, 'backups' ),
			'lists'    => static function () use ( $s, $last ) {
				return self::lists( $s, $last );
			},
			'home'     => static function () use ( $s, $last ) {
				return self::home( $s, $last );
			},
			'settings' => static function () use ( $id ) {
				return self::settings( $id );
			},
			'firewall' => static function () {
				return self::settings( 'firewall' );
			},
		);
		if ( 'home' === $part && $n > self::PARTS ) {
			self::home( $s, true, false ); // PHP was killed in every look at the page.
		}
		if ( 'standard' === $part || $n > self::PARTS || ! isset( $does[ $part ] ) || call_user_func( $does[ $part ] ) || $last ) {
			GuardNgin_Return::save( $id, array( 'todo' => $todo, 'tries' => 0 ) + ( $todo ? array() : array( 'login' => array(), 'lists' => array(), 'was' => array() ) ) );
		}
		if ( 'standard' === $part ) {
			self::standard( $id ); // Its points count only from now on. Killed here, the next night does it.
		}
		$todo || self::refresh( $id );
		return true;
	}

	/**
	 * The login page at the address that it had. Not when it is there already: then the installation has tested it.
	 *
	 * @param array $s    See GuardNgin_Return::state().
	 * @param bool  $last This is the last try.
	 * @return bool Done.
	 */
	private static function login( $s, $last ) {
		$want  = array();
		$class = GuardNgin_Standard::profile( 'login' ); // join 160: first. It brings the class of the next line along.
		$start = GuardNgin_Standard_Aios::START;
		foreach ( $s['login'] as $name => $value ) {
			$want[ substr( $name, strlen( $start ) ) ] = $value;
		}
		if ( ! $want || '' !== GuardNgin_Standard_Aios::ready() || $class::here() ) {
			return true;
		}
		$is = self::address();
		if ( '' !== $is && ( $is !== $want['login_page_slug'] || 1 === $s['tries'] + 1 ) ) {
			return true;
		}
		$old = '' === $is ? GuardNgin_Standard_Aios::read( array_keys( $want ) ) : array( 'enable_rename_login_page' => '' ) + $want;
		$ok  = null;
		try {
			GuardNgin_Standard_Aios::write( $want );
			for ( $n = 0; $n < 2 && true !== $ok; $n++ ) {
				$ok = $class::works( $want['login_page_slug'] );
			}
		} catch ( Throwable $e ) {
			$ok = false;
		}
		if ( true === $ok ) {
			GuardNgin_Events::add( 'plugin', 'return-aios', 'info', 'The login page is at its own address again', array( 'what' => 'The same address as before All-In-One Security was deleted. ' . self::door( $want['login_page_slug'] ) ) );
			return true;
		}
		GuardNgin_Standard_Aios::write( $old );
		$last && GuardNgin_Return::save( 'aios', array( 'note' => 'login' ) );
		return false;
	}

	/**
	 * The lists of WP Rocket, as far as they are empty now. What the home page was before is written down first: PHP can be killed.
	 *
	 * @param array $s    See GuardNgin_Return::state().
	 * @param bool  $last This is the last try.
	 * @return bool Done.
	 */
	private static function lists( $s, $last ) {
		$lists = GuardNgin_Standard_Rocket::lost( $s['lists'] );
		if ( ! $lists ) {
			return true;
		}
		$was = $s['was'] ? $s['was']['home'] : GuardNgin_Standard_Rocket::home();
		if ( ! is_array( $was ) ) {
			$last && self::no_lists( $lists, 'The home page gave GuardNgin no good answer, so nothing was changed.' );
			return false;
		}
		GuardNgin_Return::save( 'rocket', array( 'was' => array( 'home' => $was, 'lists' => $lists ) ) );
		GuardNgin_Standard_Rocket::give( $lists );
		return true;
	}

	/**
	 * Is the home page as before with these lists? If not, they go again at once. Without an answer it is asked again in the next requests.
	 *
	 * @param array $s    See GuardNgin_Return::state().
	 * @param bool  $last This is the last try.
	 * @param bool  $may  May it look at the page?
	 * @return bool Done.
	 */
	private static function home( $s, $last, $may = true ) {
		if ( ! $s['was'] ) {
			return true;
		}
		$bad = $may ? GuardNgin_Standard_Rocket::home( $s['was']['home'] ) : null;
		if ( '' === $bad ) {
			return true;
		}
		if ( $bad || $last ) {
			GuardNgin_Standard_Rocket::give( array_fill_keys( array_keys( $s['was']['lists'] ), array() ) );
			self::no_lists( $s['was']['lists'], ( $bad ? $bad : 'The home page gave no answer.' ) . ' So they are empty again.' );
			return true;
		}
		return false;
	}

	/**
	 * These lists of WP Rocket did not come back. A person may need them, and after this GuardNgin forgets them.
	 *
	 * @param array  $lists Name => entries.
	 * @param string $why   Reason.
	 */
	private static function no_lists( $lists, $why ) {
		$say = array();
		foreach ( $lists as $name => $list ) {
			$say[] = $name . ': ' . implode( ' ', $list );
		}
		GuardNgin_Events::add( 'plugin', 'return-rocket', 'todo', 'The lists of WP Rocket did not come back: what it leaves alone', array( 'what' => $why . ' Before it was deleted they were: ' . substr( implode( '; ', $say ), 0, 1500 ) ) );
	}

	/**
	 * UpdraftPlus forgets its backups when its settings go with it. The files are still there, and it can find them.
	 *
	 * @return bool Done.
	 */
	private static function backups() {
		if ( ! get_option( 'updraft_backup_history' ) && is_callable( array( 'UpdraftPlus_Backup_History', 'rebuild' ) ) ) {
			UpdraftPlus_Backup_History::rebuild();
		}
		return true;
	}

	/**
	 * The settings as they were at the last look.
	 *
	 * @param string $id Id of the profile.
	 * @return bool Done.
	 */
	private static function settings( $id ) {
		if ( 'updraft' === $id ) {
			self::far();
		}
		$class = GuardNgin_Standard::profile( $id );
		if ( ! $class || '' !== $class::ready() ) {
			return false; // It did not start in this request.
		}
		if ( ! GuardNgin_Standard::differs( $id ) ) {
			return true;
		}
		$r = GuardNgin_Fixes::apply( GuardNgin_Standard::FIX . $id . '-again', 'automatic' );
		return $r['ok'];
	}

	/**
	 * Did the backups go to another place, and that is forgotten? GuardNgin never keeps the access to it.
	 */
	private static function far() {
		$seen = GuardNgin_Standard::state( 'updraft' )['seen'];
		$was  = array_diff( array_filter( (array) ( isset( $seen['updraft_service'] ) ? $seen['updraft_service'] : array() ), 'is_string' ), array( 'none', '' ) );
		if ( $was && ! self::goes_far() ) {
			global $updraftplus;
			$names = isset( $updraftplus->backup_methods ) ? (array) $updraftplus->backup_methods : array();
			$say   = array();
			foreach ( $was as $one ) {
				$say[] = isset( $names[ $one ] ) ? wp_strip_all_tags( (string) $names[ $one ] ) : $one;
			}
			GuardNgin_Return::save( 'updraft', array( 'far' => $say ) );
		}
	}

	/**
	 * Do the backups go to another place?
	 *
	 * @return bool
	 */
	private static function goes_far() {
		return (bool) array_diff( array_filter( (array) GuardNgin_Lock::fresh( 'updraft_service', array() ) ), array( 'none' ) );
	}

	/**
	 * Then the standard, as in every night.
	 *
	 * @param string $id Id.
	 */
	private static function standard( $id ) {
		$fix = GuardNgin_Standard::FIX . $id;
		if ( GuardNgin_Fixes::off( $fix ) ) {
			return;
		}
		foreach ( GuardNgin_Standard::points( $id ) as $i ) {
			if ( 'fix' === $i['status'] && $fix === $i['fix'] ) {
				GuardNgin_Fixes::apply( $fix, 'automatic' );
				return;
			}
		}
	}

	// ---------------------------------------------------------------- What a person reads, and the button.

	/**
	 * A check sees the plugin at work.
	 *
	 * @param string $id Id.
	 */
	public static function seen( $id ) {
		if ( is_multisite() || GuardNgin_Runner::readonly() ) {
			return;
		}
		'updraft' === $id && GuardNgin_Return::paid();
		$s = GuardNgin_Return::state( $id );
		if ( ! $s['on'] && ! $s['work'] && ! self::in_trial() ) {
			GuardNgin_Return::came( $id );
		} elseif ( $s['on'] && $s['on'] < time() - DAY_IN_SECONDS ) {
			GuardNgin_Return::save( $id, array( 'on' => time() ) );
		}
		if ( $s['todo'] && ! wp_next_scheduled( GuardNgin_Return::OPTION ) ) {
			GuardNgin_Return::soon();
		}
	}

	/**
	 * It is not at work. What does a person read?
	 *
	 * @param string $id    Id.
	 * @param string $point Id of the point.
	 * @return array|null Items. Null = GuardNgin knows nothing about it, or the point of the installation says it.
	 */
	public static function points( $id, $point ) {
		$t = 'GuardNgin_Tools';
		$s = GuardNgin_Return::state( $id );
		if ( $s['on'] && ! $s['gone'] && ! is_multisite() && ! GuardNgin_Runner::readonly() ) {
			// Nobody has said so: an old list of plugins, a program, or somebody in the database.
			GuardNgin_Return::note( $id, self::find( $id )['there'] ? 'off' : 'deleted', 0 );
			$s = GuardNgin_Return::state( $id );
		}
		if ( ! $s['gone'] ) {
			return null;
		}
		$s                  = self::look( $id, $s, self::find( $id ) );
		list( $name, $why ) = self::SAY[ $id ];
		$no                 = array( 'fixes' => array( self::no( $id ) ) );
		$fix                = self::fix( $id );
		$team               = array( 'who' => 'team' );
		$away               = 'deleted' === $s['how'] ? 'was deleted' : 'is switched off';
		switch ( self::against( $id, $s ) ) {
			case 'leave':
				// No backup at all is never forgotten.
				return 'updraft' === $id ? array( $t::item( $point, 'info', 'UpdraftPlus stays off, so this website makes no backups with it', 'A person decided that on ' . wp_date( 'j F Y', $s['leave'] ) . '.', $fix ) + $team ) : array();
			case 'asked':
				$say = 2 === $s['asked'] ? 'A person decided that, so GuardNgin does not change it by itself.' : 'GuardNgin has brought it back once, and then somebody took it away again. So it does not do that by itself any more.';
				return array( $t::item( $point, 'ask', $name . ' ' . $away . ( 2 === $s['asked'] ? '' : ' again' ), $say . ' ' . $why . ' Bring it back with the first button. Or leave it off: then this point goes away.', $fix ) + $no + ( in_array( $id, array( 'aios', 'rocket' ), true ) ? $team : array() ) );
			case 'paid':
				return array( $t::item( $point, 'ask', 'The paid version of UpdraftPlus is missing', 'It was deleted. GuardNgin cannot download that version, and it does not install the free one in its place. Install the paid version again: GuardNgin then sets it up as it was. Or leave it off. ' . $why ) + $no + $team );
			case 'unsure':
				return array( $t::item( $point, 'ask', 'UpdraftPlus was deleted, and nobody knows which version it was', 'It went before GuardNgin could look at it. Was it the paid version? Then install that one again. If not, the first button installs the free one. Or leave it off: then this point goes away. ' . $why, $fix ) + $no );
			case 'missing':
				return array( $t::item( $point, 'ask', 'WP Rocket is missing', 'It was deleted. ' . $why . ' GuardNgin cannot install it. Upload it again under Plugins. Then press the first button, or switch it on yourself: GuardNgin sets it up as it was. Or leave it off: then this point goes away.', $fix ) + $no + $team );
			case 'cannot':
				return array( $t::item( $point, 'ask', 'WP Rocket is switched off, and GuardNgin cannot switch it on', GuardNgin_Cache_Swap::no( array() )[0] . ' ' . $why . ' When that is solved, press the first button. Or leave it off: then this point goes away.', $fix ) + $no + $team );
			case 'closed':
				return array( $t::item( $point, 'ask', $name . ' ' . $away . ', and GuardNgin may not change files on this website', GuardNgin_Standard_Install::closed( $name ) . ' ' . $why, $fix ) + $no + $team );
			case 'old':
				return array( $t::item( $point, 'ask', $name . ' ' . $away, 'That was more than ' . GuardNgin_Return::OLD / DAY_IN_SECONDS . ' days ago, so GuardNgin does not change it by itself any more. ' . $why . ' Bring it back with the first button. Or leave it off: then this point goes away.', $fix ) + $no + ( in_array( $id, array( 'aios', 'rocket' ), true ) ? $team : array() ) );
			case 'failed':
				// The other two have a point for that with the reason in it.
				return in_array( $id, array( 'vault', 'rocket' ), true ) ? array( $t::item( $point, 'ask', $name . ' could not be brought back', 'The website works as before. The reason is in History, and GuardNgin does not try it again by itself. ' . $why, $fix ) + $no + $team ) : null;
			case 'other':
				return null;
		}
		if ( ! wp_next_scheduled( GuardNgin_Return::OPTION ) && ! GuardNgin_Runner::readonly() ) {
			GuardNgin_Return::soon();
		}
		$when = $s['due'] > time() + HOUR_IN_SECONDS ? 'on ' . wp_date( 'j F, H:i', $s['due'] ) : 'within an hour';
		return array( $t::item( $point, 'info', $name . ' ' . $away . ', and GuardNgin brings it back', 'It does that ' . $when . ', tests the website, and sets it up as it was. ' . $why . ( $s['login'] ? ' Until then the login page is at the usual address of WordPress: wp-login.php. After "Leave it off" it stays there, and the address from before does not work any more.' : '' ), $fix ) + $no + array( 'at_work' => $s['due'] ? $s['due'] : true ) ); // The area does not say "Good" for it.
	}

	/**
	 * Plugins that are off and that GuardNgin brings back, or asks about: nobody should read at the same time that they can be deleted.
	 *
	 * @param string $file Folder/file.php.
	 * @return bool
	 */
	public static function waits_for( $file ) {
		$id = GuardNgin_Return::id( $file );
		return $id && GuardNgin_Return::holds( $id );
	}

	/**
	 * One line for some days: it was away, and it is back.
	 *
	 * @return array Items.
	 */
	public static function news() {
		$names = array();
		$say   = array();
		$out   = array();
		foreach ( array_keys( GuardNgin_Return::PLUGINS ) as $id ) {
			$s = GuardNgin_Return::state( $id );
			if ( ! $s['gone'] && $s['back'] > time() - self::DAYS * DAY_IN_SECONDS ) {
				$names[] = self::SAY[ $id ][0];
				$say[]   = self::SAY[ $id ][0] . ': since ' . wp_date( 'j F, H:i', $s['back'] ) . '.' . ( 'hand' === $s['note'] ? ' Somebody installed it again.' : ' The website was tested after that.' );
				if ( 'login' === $s['note'] && '' === self::address() ) {
					$out[] = GuardNgin_Tools::item( 'updates-back-login', 'ask', 'The login page is at the usual address of WordPress again', 'All-In-One Security was removed and is back, but its own login address did not work in the test of GuardNgin. So people log in at wp-login.php now. Tell them, or set the address again in All-In-One Security under Brute Force > Rename login page, and try it.' ) + array( 'who' => 'team' );
				}
			}
		}
		$last = array_pop( $names );
		return array_merge( $out, $last ? array( GuardNgin_Tools::item( 'updates-back', 'info', ( $names ? implode( ', ', $names ) . ' and ' . $last . ' were removed and are back' : $last . ' was removed and is back' ), implode( ' ', $say ) ) ) : array() );
	}

	/**
	 * The backups went to another place, and they do not any more.
	 *
	 * @return array Items.
	 */
	public static function places() {
		$far = GuardNgin_Return::state( 'updraft' )['far'];
		if ( ! $far ) {
			return array();
		}
		if ( self::goes_far() ) {
			GuardNgin_Return::save( 'updraft', array( 'far' => array() ) );
			return array();
		}
		return array( GuardNgin_Tools::item( 'backup-place', 'ask', 'The backups do not go to another place any more', 'Before UpdraftPlus was removed it also sent them to: ' . implode( ', ', $far ) . '. Its settings went with it, and GuardNgin never keeps the access to such a place. Open UpdraftPlus > Settings and connect it again. Until then the backups are only on the server of this website.' ) );
	}

	/**
	 * The button "Leave it off".
	 *
	 * @param string $id Id.
	 * @return array ok, message, old, new.
	 */
	public static function leave( $id ) {
		$name = self::SAY[ $id ][0];
		$now  = self::find( $id );
		if ( $now['on'] && $now['there'] ) {
			return array( 'ok' => false, 'message' => $name . ' is on again. Nothing was changed.' );
		}
		$s = GuardNgin_Return::state( $id );
		GuardNgin_Return::save( $id, array( 'leave' => time(), 'gone' => $s['gone'] ? $s['gone'] : time(), 'how' => $now['there'] ? 'off' : 'deleted', 'due' => 0, 'on' => 0 ) );
		return array( 'ok' => true, 'message' => $name . ' stays off. GuardNgin does not ask about it any more.', 'old' => array(), 'new' => array() );
	}

	/**
	 * Undo of that button.
	 *
	 * @param string $id Id.
	 * @return array ok, message.
	 */
	public static function ask( $id ) {
		$s = GuardNgin_Return::state( $id );
		if ( $s['leave'] ) {
			GuardNgin_Return::save( $id, array( 'leave' => 0, 'asked' => 2 ) );
		}
		return array( 'ok' => true, 'message' => 'The next check asks about ' . self::SAY[ $id ][0] . ' again.' );
	}

	/**
	 * The page says what is there now.
	 *
	 * @param string $id Id.
	 */
	private static function refresh( $id ) {
		$all = GuardNgin_Lock::fresh( GuardNgin_Runner::RESULTS );
		GuardNgin_Job::clock();
		foreach ( array( self::STEPS[ $id ], 'updates:compare' ) as $part ) {
			if ( isset( $all[ explode( ':', $part )[0] ] ) ) {
				GuardNgin_Runner::slice( $part );
			}
		}
		GuardNgin_Job::clock( null );
	}
}
