<?php
/**
 * All-In-One Security takes the place of another security plugin.
 *
 * At no moment both firewalls are off. So All-In-One Security comes first, is set up and proven beside the other one, and only then the
 * other one goes. Wordfence can run before every page: the file wordfence-waf.php, named in .user.ini or .htaccess. Every PHP process
 * reads .user.ini again at its own time, mostly after 5 minutes, and a page stops when PHP asks for a file that is gone. So:
 *
 * 1. aios-bootstrap.php loads wordfence-waf.php first and then its own firewall. Whichever of the two files a process loads, one
 *    firewall is on.
 * 2. The line of Wordfence goes. After the time of PHP no process asks for its file any more.
 * 3. aios-bootstrap.php without Wordfence, then the plugin off, then its file. The way back is the same in the other order.
 *
 * Small steps, each in a request of its own, and each one can be done twice. The timer for the next one is planned before the work. A
 * step that is killed is done again. What goes is written into the note first. One plugin at a time. What the plugin leaves goes after it
 * with a copy, see GuardNgin_Goes and GuardNgin_Clean.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-quiet.php';
require_once __DIR__ . '/class-guardngin-text.php';
require_once __DIR__ . '/class-guardngin-sealed.php';

/**
 * Class GuardNgin_Security_Swap
 */
class GuardNgin_Security_Swap {

	/** Option: the change that is running, loaded with every page as long as it runs. After it: what came of it. See blank(). */
	const STATE = 'guardngin_security_swap';

	/** Option: name of a plugin => the note of its change. Undo needs it, and it says that this plugin may be deleted. */
	const OLD = 'guardngin_security_old';

	/** Timer. */
	const HOOK = 'guardngin_security_swap';

	/** The fixes: by itself, and after a question. */
	const FIX = 'security-swap';
	const ASK = 'security-swap-yes';

	/** The installation of All-In-One Security alone. */
	const FIRST = 'standard-aios-install';

	/** The point. */
	const ID = 'security-other';

	const AIOS = 'all-in-one-wp-security-and-firewall/wp-security.php';

	/** So many days can it be taken back. The copy of the files is kept as long. */
	const DAYS = 30;

	/** A step that stopped so many times is not tried again. */
	const TRIES = 3;

	/** Seconds until a step that was killed is done again. The lock of GuardNgin has its end by then. */
	const AGAIN = 95;

	/** Hours until an Undo does not wait any longer for the files. */
	const FILES = 6;

	/** What the 6G firewall of All-In-One Security refuses, and what nobody else sends: a part of its list of bad robots. */
	const ROBOT = 'GuardNgin xxxyy';

	/** Stays in the place of a file that some settings file still names. Without it PHP would stop there. */
	const PLACE = "<?php\n// Nothing runs here any more. Do not delete this file: a settings file of PHP still asks for it.\n";

	/**
	 * The plugins, by their names in GuardNgin_Clean_List. Each was read on 2027-01-01. lines = its lines in .htaccess. shim = its file in
	 * mu-plugins. All others are for a person, see GuardNgin_Standard_Install.
	 */
	const PLUGINS = array(
		'wordfence'      => array( 'name' => 'Wordfence', 'file' => 'wordfence/wordfence.php' ),
		'solid-security' => array( 'name' => 'Solid Security', 'file' => 'better-wp-security/better-wp-security.php', 'lines' => '~^# BEGIN (?:Kadence|Solid|iThemes) Security\b.*?^# END (?:Kadence|Solid|iThemes) Security\b[^\r\n]*(?:\R|\z)~ms' ),
		'defender'       => array( 'name' => 'Defender', 'file' => 'defender-security/wp-defender.php', 'lines' => '~^## WP Defender\b.*?## WP Defender - End ##[^\r\n]*(?:\R|\z)|^# WP Defender - Begin.*?^# WP Defender - End[^\r\n]*(?:\R|\z)~ms' ),
		'sucuri'         => array( 'name' => 'Sucuri', 'file' => 'sucuri-scanner/sucuri.php' ),
		'loginizer'      => array( 'name' => 'Loginizer', 'file' => 'loginizer/loginizer.php' ),
		'login-limits'   => array( 'name' => 'Limit Login Attempts Reloaded', 'file' => 'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php' ),
		'imunify'        => array( 'name' => 'Imunify Security', 'file' => 'imunify-security/imunify-security.php', 'shim' => 'imunify-security-bots.php' ),
	);

	/** The lines of Wordfence that load its firewall, in the settings files of the public folder. An empty line above goes too, but never the end of the line above: that one would become one with the line below. */
	const LINES = array(
		'.user.ini' => '~(?:(?<=\n)\R)?^;[ \t]*Wordfence WAF\b.*?^;[ \t]*END Wordfence WAF[^\r\n]*(?:\R|\z)~ms',
		'php.ini'   => '~(?:(?<=\n)\R)?^;[ \t]*Wordfence WAF\b.*?^;[ \t]*END Wordfence WAF[^\r\n]*(?:\R|\z)~ms',
		'.htaccess' => '~(?:(?<=\n)\R)?^#[ \t]*Wordfence WAF\b.*?^#[ \t]*END Wordfence WAF[^\r\n]*(?:\R|\z)~ms',
	);

	/** The only file that GuardNgin takes for the early firewall of Wordfence. No quote and no backslash: the path is written into a PHP file. */
	const EARLY = '~^[^\'"\\\\<>\x00-\x1f]*/wordfence-waf\.php$~D';

	/** The state of this request. @var array */
	private static $s = array();

	/** Is the next step asked for at the end of this request? @var bool */
	private static $kick = false;

	/** Only for the tests: what stands between two requests. @var callable|null */
	public static $here = null;

	// ---------------------------------------------------------------- State.

	/**
	 * The change that is running, or the last one. Files are written from it, so only one with the seal of GuardNgin counts.
	 *
	 * @param bool $fresh From the database itself.
	 * @return array Empty = there was none, or GuardNgin did not write it.
	 */
	public static function state( $fresh = false ) {
		$s = GuardNgin_Sealed::read( self::STATE, $fresh );
		return isset( $s['stage'], $s['end'], $s['slug'] ) && isset( self::PLUGINS[ $s['slug'] ] ) ? $s + self::blank() : array();
	}

	/**
	 * Is it running?
	 *
	 * @return bool
	 */
	public static function is_open() {
		$s = self::state();
		return $s && ! $s['end'];
	}

	/**
	 * Is it at work on the website now? Not while an Undo waits for the files of the plugin: GuardNgin_Clean brings them back and would wait
	 * for this. join 160: and not in "nothing", which only writes the end. With a clean-up that is still on, each one would wait for the other.
	 *
	 * @return bool
	 */
	public static function holds() {
		return self::is_open() && ! in_array( self::state()['stage'], array( 'files', 'nothing' ), true );
	}

	/**
	 * An empty state.
	 *
	 * time, at (a step runs since), tries (stopped so many times), n (waits or errors in this step), fix, by, slug. was (pages), test.
	 * on (was All-In-One Security on before?), first (did its firewall run first before?), boot (its file before). early (path of the old
	 * firewall that runs before every page), every (seconds of PHP), until (when every process has read the settings file again). pairs
	 * (settings file => old lines, and what stands there now). lines (taken out of .htaccess), waf, shim (content of files that go). probe
	 * (answer to a bad robot before), ran (parts that were started). why, half (the way back was not complete), undo, end, ok. left (since
	 * when All-In-One Security is still on after Undo, because the login address comes from it), rest (only that part of Undo runs).
	 *
	 * @return array
	 */
	private static function blank() {
		return array( 'stage' => '', 'time' => time(), 'at' => 0, 'tries' => 0, 'n' => 0, 'fix' => self::FIX, 'by' => '', 'slug' => '', 'was' => array(), 'test' => array(), 'on' => false, 'first' => false, 'boot' => null, 'early' => '', 'every' => 300, 'until' => 0, 'pairs' => array(), 'lines' => '', 'waf' => null, 'shim' => null, 'probe' => 0, 'ran' => array(), 'why' => '', 'half' => false, 'undo' => false, 'rest' => false, 'left' => 0, 'end' => 0, 'ok' => false );
	}

	/**
	 * Keep the state.
	 *
	 * @return bool Is it saved?
	 */
	private static function save() {
		return GuardNgin_Sealed::put( self::STATE, self::$s, ! self::$s['end'] );
	}

	/**
	 * The notes of earlier changes.
	 *
	 * @param string $slug Name. Empty = all.
	 * @return array
	 */
	private static function notes( $slug = '' ) {
		$all = array_intersect_key( GuardNgin_Sealed::read( self::OLD ), self::PLUGINS );
		return '' === $slug ? $all : ( isset( $all[ $slug ]['time'] ) ? $all[ $slug ] + array( 'done' => 0, 'back' => 0, 'asked' => 0 ) + self::blank() : array() );
	}

	/**
	 * Change the note of one plugin.
	 *
	 * @param string $slug Name.
	 * @param array  $new  Name => value.
	 * @return bool Is it saved?
	 */
	private static function note( $slug, $new ) {
		$all          = self::notes();
		$all[ $slug ] = $new + ( isset( $all[ $slug ] ) ? $all[ $slug ] : array() );
		return GuardNgin_Sealed::put( self::OLD, $all );
	}

	/**
	 * Did GuardNgin change this plugin to All-In-One Security, and is it still so?
	 *
	 * @param string $slug Name.
	 * @return bool
	 */
	private static function is_changed( $slug ) {
		$note = isset( self::PLUGINS[ $slug ] ) ? self::notes( $slug ) : array();
		return $note && $note['done'] && ! $note['back'] && ! GuardNgin_Tools::active( self::PLUGINS[ $slug ]['file'] ) && GuardNgin_Tools::active( self::AIOS );
	}

	/**
	 * May the plugin itself be deleted because of that? Not when somebody has asked for Undo, also when it could not be switched on again.
	 *
	 * @param string $slug Name.
	 * @return bool
	 */
	public static function handed( $slug ) {
		return self::is_changed( $slug ) && ! self::notes( $slug )['asked'];
	}

	/**
	 * Plan the next step.
	 *
	 * @param int $seconds 0 = at once. Then the website is asked for it at the end of this request, so that it does not need a visitor.
	 */
	private static function soon( $seconds = 0 ) {
		GuardNgin_Schedule::at( self::HOOK, time() + $seconds ); // lane cache-only: it reads the list of timers again first.
		if ( ! $seconds && ! self::$kick && ! GuardNgin_Schedule::follow() ) {
			self::$kick = true;
			register_shutdown_function( array( __CLASS__, 'kick' ) );
		}
	}

	/** Ask the website for its timers once, at the end of this request. See GuardNgin_Cache_Swap::kick(). */
	public static function kick() {
		if ( self::$kick && ! GuardNgin_Quiet::over() ) {
			wp_remote_post( site_url( 'wp-cron.php' ), array( 'timeout' => 0.01, 'blocking' => false, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- of WordPress.
		}
		self::$kick = false;
	}

	/** In every request while a change is running: a timer that got lost is planned again. */
	public static function watch() {
		if ( self::is_open() && ! GuardNgin_Runner::readonly() && ! wp_next_scheduled( self::HOOK ) && self::state()['at'] <= time() - self::AGAIN ) {
			self::soon();
		}
	}

	/** GuardNgin is switched off. At every step one firewall is on and the website works, so nothing has to go back in a hurry. */
	public static function release() {
		wp_clear_scheduled_hook( self::HOOK );
		self::$kick = false;
	}

	// ---------------------------------------------------------------- Can it be done?

	/**
	 * The plugins of the list that are on. The one with the early firewall comes first.
	 *
	 * @return string[] Names.
	 */
	public static function active() {
		$out = array();
		foreach ( self::PLUGINS as $slug => $p ) {
			if ( GuardNgin_Tools::active( $p['file'] ) ) {
				$out[] = $slug;
			}
		}
		return $out;
	}

	/**
	 * Is this the folder of a plugin that has its own point here, because it is on?
	 *
	 * @param string $folder Folder.
	 * @return bool
	 */
	public static function knows( $folder ) {
		return in_array( $folder, self::folders(), true );
	}

	/** Folders of the plugins of the list that are on. @return string[] */
	private static function folders() {
		return array_map(
			static function ( $slug ) {
				return dirname( self::PLUGINS[ $slug ]['file'] );
			},
			self::active()
		);
	}

	/**
	 * Plugins that All-In-One Security may come beside now, for a short time. Only while a change runs.
	 *
	 * @param string $id Id of the standard plugin that comes.
	 * @return string[] Folders.
	 */
	public static function beside( $id ) {
		return 'aios' === $id && self::is_open() ? self::folders() : array();
	}

	/**
	 * Files in mu-plugins that belong to these plugins.
	 *
	 * @param string[] $folders Folders.
	 * @return string[] Names.
	 */
	public static function shims( $folders ) {
		$out = array();
		foreach ( self::PLUGINS as $p ) {
			if ( isset( $p['shim'] ) && in_array( dirname( $p['file'] ), $folders, true ) ) {
				$out[] = $p['shim'];
			}
		}
		return $out;
	}

	/**
	 * Is All-In-One Security here instead of another plugin, so that the website would be without one when it goes?
	 *
	 * @param int $time Only a change that ended after this time. 0 = any.
	 * @return bool
	 */
	public static function instead( $time = 0 ) {
		foreach ( self::notes() as $slug => $note ) {
			if ( ! empty( $note['done'] ) && $note['done'] >= $time && self::is_changed( $slug ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The old firewall that aios-bootstrap.php loads first, as long as the change is at that point.
	 *
	 * @return string Path. Empty = none.
	 */
	public static function chain() {
		$s = self::state();
		return $s && ! $s['end'] && in_array( $s['stage'], array( 'install', 'set', 'fire', 'line', 'wait', 'back_line', 'back_wait' ), true ) && self::is_early( $s['early'] ) ? $s['early'] : '';
	}

	/**
	 * Can this be the path of the early firewall of Wordfence? Asked again at each place that writes it or writes to it.
	 *
	 * @param mixed $path Path.
	 * @return bool
	 */
	public static function is_early( $path ) {
		return is_string( $path ) && 1 === preg_match( self::EARLY, $path ) && false === strpos( $path, '/../' );
	}

	/**
	 * Is there something that a person has to decide, or that only a person can do?
	 *
	 * @param string $slug Name.
	 * @return array Kind (address, paid, codes) and a sentence. Empty = no.
	 */
	public static function asks( $slug ) {
		global $wpdb;
		$name = self::PLUGINS[ $slug ]['name'];
		$meta = static function ( $key ) use ( $wpdb ) {
			return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT umeta_id FROM $wpdb->usermeta WHERE meta_key = %s AND meta_value NOT IN ( '', 'a:0:{}' ) LIMIT 1", $key ) );
		};
		$part = static function ( $option, $key ) {
			$is = get_site_option( $option );
			$is = is_string( $is ) ? json_decode( $is, true ) : $is;
			return is_array( $is ) && isset( $is[ $key ] ) ? $is[ $key ] : null;
		};
		$table = static function ( $name ) use ( $wpdb ) {
			$is = $wpdb->base_prefix . $name;
			return 0 === strcasecmp( (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $is ) ) ), $is ) ? $is : '';
		};
		$door  = false;
		$codes = false;
		$paid  = false;
		if ( 'wordfence' === $slug ) {
			$config = $table( 'wfconfig' );
			$keys   = $table( 'wfls_2fa_secrets' );
			$paid   = $config && (bool) $wpdb->get_var( "SELECT val FROM `$config` WHERE name = 'isPaid'" ); // phpcs:ignore WordPress.DB
			$codes  = $keys && $wpdb->get_var( "SELECT id FROM `$keys` LIMIT 1" ); // phpcs:ignore WordPress.DB
			$keys   = $table( 'wfls_passkeys' );
			$codes  = $codes || ( $keys && $wpdb->get_var( "SELECT id FROM `$keys` LIMIT 1" ) ); // phpcs:ignore WordPress.DB
		} elseif ( 'solid-security' === $slug ) {
			$door  = ! empty( $part( 'itsec-storage', 'hide-backend' )['enabled'] );
			$keys  = $table( 'itsec_webauthn_credentials' );
			$codes = $meta( '_two_factor_enabled_providers' ) || ( $keys && $wpdb->get_var( "SELECT id FROM `$keys` WHERE trashed_at IS NULL LIMIT 1" ) ); // phpcs:ignore WordPress.DB
		} elseif ( 'defender' === $slug ) {
			$door  = ! empty( $part( 'wd_masking_login_settings', 'enabled' ) ) && '' !== (string) $part( 'wd_masking_login_settings', 'mask_url' );
			$codes = $meta( 'wd_2fa_enabled_providers' );
		} elseif ( 'sucuri' === $slug ) {
			$paid  = class_exists( 'SucuriScanOption', false ) && '' !== (string) SucuriScanOption::getOption( ':cloudproxy_apikey' );
			$codes = $meta( 'sucuriscan_topt_secret_key' );
		} elseif ( 'loginizer' === $slug ) {
			$paid = GuardNgin_Tools::active( 'loginizer-security/loginizer-security.php' ) || ! empty( $part( 'loginizer_license', 'license' ) );
		} elseif ( 'login-limits' === $slug ) {
			$paid  = 'custom' === get_option( 'limit_login_active_app' );
			$codes = (bool) get_option( 'limit_login_mfa_enabled' );
		}
		if ( $door ) {
			return array( 'address', 'The login page of this website has an address of its own, and it comes from ' . $name . '. Without the plugin people would not find the login page.' );
		}
		if ( $paid ) {
			return array( 'paid', 'Somebody pays for ' . $name . ' on this website.' );
		}
		return $codes ? array( 'codes', 'People log in with a second code, or with a key of their device, from ' . $name . '. After the change the password alone is enough, until each of them sets a second code up in All-In-One Security.' ) : array();
	}

	/**
	 * Why can it not be done here at this time?
	 *
	 * @param string $slug Name.
	 * @return string Empty = it can. Else a sentence.
	 */
	public static function no( $slug ) {
		if ( is_multisite() ) {
			return 'In a network of websites GuardNgin does not change the security plugin.';
		}
		if ( ! wp_is_file_mod_allowed( 'guardngin_security' ) ) {
			return 'This website does not allow changes to its files (DISALLOW_FILE_MODS).';
		}
		$why = '';
		if ( ! GuardNgin_Goes::newest( $why ) ) {
			return 'It waits, because ' . $why . '.';
		}
		$others = self::others();
		return $others ? 'Another security plugin is on too, and GuardNgin does not change that one: ' . implode( ', ', $others ) . '.' : '';
	}

	/** Other security plugins that are on, and that GuardNgin does not change. @return string[] Names. */
	private static function others() {
		return GuardNgin_Standard_Install::unknown( self::folders() );
	}

	/**
	 * Does one of them only wait for a fresh backup? Then GuardNgin makes one.
	 *
	 * @return string The reason, to stand behind "because". Empty = no.
	 */
	public static function needs() {
		return '' === self::next() ? '' : self::backup();
	}

	/**
	 * Is there nothing but a fresh backup that is missing?
	 *
	 * @return string The reason, to stand behind "because". Empty = there is one, or something else is in the way.
	 */
	private static function backup() {
		$why = '';
		return is_multisite() || ! wp_is_file_mod_allowed( 'guardngin_security' ) || GuardNgin_Goes::newest( $why ) || self::others() /* lane https-only: as in no() */ ? '' : $why;
	}

	/**
	 * The next one that goes by itself.
	 *
	 * @return string Name. Empty = none.
	 */
	private static function next() {
		$off = GuardNgin_Fixes::off( self::FIX );
		foreach ( $off && 'undone' === $off['why'] ? array() : self::active() as $slug ) {
			if ( ! self::notes( $slug ) && ! self::asks( $slug ) ) {
				return $slug;
			}
		}
		return '';
	}

	// ---------------------------------------------------------------- What a person reads.

	/**
	 * The point when somebody has changed the note of GuardNgin in the database. It says it once, and for 30 days.
	 *
	 * @return array Items.
	 */
	public static function strange() {
		$t = 'GuardNgin_Tools';
		self::refuse();
		$s = self::state();
		return ! empty( $s['refused'] ) && $s['refused'] > time() - self::DAYS * DAY_IN_SECONDS ? array( $t::item( 'security-note-changed', 'info', 'A note of GuardNgin in the database was changed', $s['why'] . ' That was on ' . wp_date( 'j F Y', $s['refused'] ) . '. New security keys in wp-config.php do this too. When nobody has changed them, look who can write into the database.' ) + array( 'who' => 'team' ) ) : array();
	}

	/**
	 * The point about other security plugins that are on.
	 *
	 * @return array|null Items. Null = this is none of the plugins that GuardNgin changes.
	 */
	public static function points() {
		$t    = 'GuardNgin_Tools';
		$team = array( 'who' => 'team' );
		self::rest();
		if ( self::is_open() ) {
			$s = self::state();
			if ( $s['rest'] ) {
				return array( $t::item( self::ID, 'info', 'GuardNgin is switching All-In-One Security off', self::PLUGINS[ $s['slug'] ]['name'] . ' is back and protects the website. This takes some minutes, also when this page is closed. The result comes in History.' ) + array( 'at_work' => $s['time'], 'waits' => true ) );
			}
			return array( $t::item( self::ID, 'info', $s['undo'] ? 'GuardNgin is bringing ' . self::PLUGINS[ $s['slug'] ]['name'] . ' back' : 'GuardNgin is changing the security plugin', self::goes_on() ) + array( 'at_work' => $s['time'], 'waits' => true ) );
		}
		$on = self::active();
		if ( ! $on ) {
			return null;
		}
		$list = GuardNgin_Tools::join( array_map( static function ( $slug ) {
			return self::PLUGINS[ $slug ]['name'];
		}, $on ), 5 );
		$title = 'Another security plugin protects this website: ' . $list;
		$slug  = self::next();
		if ( '' !== $slug ) {
			$name = self::PLUGINS[ $slug ]['name'];
			$why  = self::no( $slug );
			$off  = GuardNgin_Fixes::off( self::FIX );
			$last = $off && 'failed' === $off['why'] ? ' The last try was on ' . wp_date( 'j F Y', $off['time'] ) . ': ' . $off['message'] : '';
			if ( '' !== $why || $last ) {
				// fix-160-wait: looked at again each hour and each night, until there is a backup, or until the day of the next try.
				$wait = '' !== self::backup() ? array( 'waits' => true ) : ( '' === $why && $off['until'] ? array( 'waits' => array( 'until' => $off['until'] ) ) : array() );
				return array( $t::item( self::ID, 'info', $title, 'GuardNgin changes it to All-In-One Security by itself. Until then ' . $name . ' stays on. ' . trim( $why . $last ), '' ) + $team + $wait );
			}
			$first = GuardNgin_Fixes::hole_first(); // lane https-only
			return array( $t::item( self::ID, 'fix', $title, 'GuardNgin changes it to All-In-One Security in ' . ( '' === $first ? 'the next night. ' : 'a night after the update of ' . $first . ', because that update closes a known hole. ' ) . self::how( $name ), self::FIX ) + $team );
		}
		$slug = $on[0];
		$name = self::PLUGINS[ $slug ]['name'];
		$ask  = self::asks( $slug );
		if ( $ask && 'address' === $ask[0] ) {
			return array( $t::item( self::ID, 'info', $title, $ask[1] . ' So ' . $name . ' stays.' . self::both( $slug ) ) + $team );
		}
		$note = self::notes( $slug );
		$say  = $ask ? $ask[1] : ( $note && $note['back'] ? 'Somebody brought ' . $name . ' back on ' . wp_date( 'j F Y', $note['back'] ) . ', so it stays.' : ( $note ? $name . ' was changed to All-In-One Security on ' . wp_date( 'j F Y', $note['done'] ) . ', and it is on again. Somebody has installed it, or the hosting company does that on its own. So it stays.' : 'Undo was pressed after an earlier change, so ' . $name . ' stays.' ) );
		$why  = self::no( $slug );
		$say .= self::both( $slug );
		return array( $t::item( self::ID, $ask ? 'ask' : 'info', $ask ? 'May GuardNgin put All-In-One Security in the place of ' . $name . '?' : $title, $say . ' ' . ( '' === $why ? 'The button changes it to All-In-One Security. ' . self::how( $name ) : $why ), '' === $why ? self::ASK : '' ) + ( '' === $why && $ask ? array( 'who' => 'you', 'confirm' => $ask[1] . ' Go on?' ) : $team ) + ( '' !== self::backup() ? array( 'waits' => true ) : array() ) );
	}

	/**
	 * After Undo: All-In-One Security is still on beside the old one. What to do?
	 *
	 * @param string $slug Name.
	 * @return string With a space before it. Empty = it is not so.
	 */
	private static function both( $slug ) {
		$note = self::notes( $slug );
		if ( ! $note || ! $note['back'] || $note['on'] || ! GuardNgin_Tools::active( self::AIOS ) ) {
			return '';
		}
		return ' ' . ( $note['left'] ? self::next_step() : 'All-In-One Security is on too, and one security plugin is enough: switch one of them off under Plugins.' );
	}

	/**
	 * The login address keeps All-In-One Security on. How does it go?
	 *
	 * @return string
	 */
	private static function next_step() {
		$fix  = GuardNgin_Standard::FIX . 'login';
		$line = array_filter(
			GuardNgin_Fixes::log(),
			static function ( $line ) use ( $fix ) {
				return $fix === $line['fix'] && $line['ok'] && ! $line['undone'] && is_array( $line['old'] );
			}
		);
		$all  = GuardNgin_Fixes::all();
		return 'All-In-One Security is still on, because the address of the login page comes from it. To finish: ' . ( $line && isset( $all[ $fix ] )
			? 'press Undo at "' . $all[ $fix ]['title'] . '" in History.'
			: 'switch "Rename login page" off in All-In-One Security, and tell everybody who logs in.' ) . ' Then GuardNgin switches All-In-One Security off by itself.';
	}

	/**
	 * How it goes, for a person.
	 *
	 * @param string $name Name of the plugin.
	 * @return string
	 */
	private static function how( $name ) {
		return 'First the new firewall is on and tested, then ' . $name . ' goes, with a copy. The website is tested after each step, and it goes back when something is not as before. Undo works for ' . self::DAYS . ' days.';
	}

	/**
	 * What a person reads as long as it runs.
	 *
	 * @return string
	 */
	public static function goes_on() {
		return 'It goes in small steps, and one firewall is always on. PHP needs some minutes to notice a change, so this takes about 20 minutes, also when this page is closed. The result comes in History.';
	}

	// ---------------------------------------------------------------- Start.

	/**
	 * The fix: only the start. The steps come with the timer.
	 *
	 * @param string $fix  FIX or ASK.
	 * @param bool   $auto By itself?
	 * @return array ok, message.
	 */
	public static function start( $fix, $auto ) {
		$no = static function ( $why, $later = true ) {
			return array( 'ok' => false, 'message' => $why . ' Nothing was changed.' ) + ( $later ? array( 'later' => 'night' ) : array() );
		};
		if ( self::is_open() ) {
			return $no( 'GuardNgin is changing the security plugin already.' );
		}
		$slug = self::next();
		if ( self::ASK === $fix && '' === $slug ) {
			foreach ( self::active() as $one ) {
				$ask  = self::asks( $one );
				$slug = '' === $slug && ( ! $ask || 'address' !== $ask[0] ) ? $one : $slug;
			}
		}
		if ( '' === $slug ) {
			return $no( 'There is no other security plugin that GuardNgin changes.', false );
		}
		if ( $auto && ! GuardNgin_Schedule::is_night() ) {
			return $no( 'This goes by itself only at night.' );
		}
		$why = self::no( $slug );
		if ( '' !== $why ) {
			return $no( $why );
		}
		self::$s = array( 'stage' => 'look', 'fix' => $fix, 'by' => $auto ? 'automatic' : '', 'slug' => $slug ) + self::blank();
		if ( ! self::begin() ) {
			return $no( 'The database did not keep a note of GuardNgin.' );
		}
		return array( 'ok' => true, 'message' => 'All-In-One Security takes the place of ' . self::PLUGINS[ $slug ]['name'] . '. ' . self::goes_on() );
	}

	/**
	 * Keep the state and plan the first step.
	 *
	 * @return bool
	 */
	private static function begin() {
		if ( ! self::save() ) {
			delete_option( self::STATE );
			return false;
		}
		self::soon();
		return true;
	}

	/**
	 * The note that belongs to a line in History.
	 *
	 * @param int $time Time of the line.
	 * @return string Name of the plugin. Empty = there is none, or it was taken back.
	 */
	private static function of( $time ) {
		foreach ( array_keys( self::notes() ) as $slug ) {
			$note = self::notes( $slug );
			if ( $note && $note['done'] && ! $note['back'] && abs( $note['time'] - $time ) <= 5 * MINUTE_IN_SECONDS ) {
				return $slug;
			}
		}
		return '';
	}

	/**
	 * Can this change still be taken back?
	 *
	 * @param int $time When was it?
	 * @return bool
	 */
	public static function can_undo( $time ) {
		$slug = self::of( $time );
		return '' !== $slug && self::notes( $slug )['done'] > time() - self::DAYS * DAY_IN_SECONDS && ! GuardNgin_Tools::active( self::PLUGINS[ $slug ]['file'] );
	}

	/**
	 * Undo: the old plugin comes back, with its files, its settings and its firewall, and is on. Only then All-In-One Security goes.
	 *
	 * @param int $time When was the change that is taken back?
	 * @return array ok, message.
	 */
	public static function undo( $time ) {
		$slug = self::of( $time );
		$no   = static function ( $why ) {
			return array( 'ok' => false, 'message' => $why . ' Nothing was put back.' );
		};
		if ( self::is_open() ) {
			return $no( 'GuardNgin is still changing the security plugin. Try it again when that is over.' );
		}
		if ( ! self::can_undo( $time ) ) {
			return $no( 'This cannot be taken back any more: the plugin is on again, or its copy is gone.' );
		}
		// First this: from now on it does not go any more, whatever comes of it.
		if ( ! self::note( $slug, array( 'asked' => time() ) ) ) {
			return $no( 'The database did not keep a note of GuardNgin.' );
		}
		// join 160: at and tries too. When PHP was killed in the last step of the change, the note still has them, and Undo would give up at once.
		self::$s = array( 'stage' => 'files', 'undo' => true, 'left' => 0, 'time' => time(), 'at' => 0, 'tries' => 0, 'ran' => array(), 'end' => 0, 'n' => 0, 'why' => '', 'half' => false, 'was' => array(), 'seen' => false, 'test' => array(), 'from' => $time ) + self::notes( $slug );
		return self::begin() ? array( 'ok' => true, 'message' => self::PLUGINS[ $slug ]['name'] . ' comes back. ' . self::goes_on() ) : $no( 'The database did not keep a note of GuardNgin.' );
	}

	/**
	 * The last part of an Undo that had to wait: nothing needs All-In-One Security any more, and the old plugin is on. Asked whenever its points
	 * are made, so also right after Undo of the login page. It tries it once. Then the point says that both are on.
	 */
	private static function rest() {
		if ( self::is_open() || is_multisite() || GuardNgin_Runner::readonly() || GuardNgin_Suspect::since() /* join 1.7.0: nothing goes by itself in an emergency */ || '' !== GuardNgin_Standard::others_work() ) {
			return;
		}
		foreach ( array_keys( self::notes() ) as $slug ) {
			$note = self::notes( $slug );
			if ( ! $note || ! $note['left'] ) {
				continue;
			}
			if ( ! GuardNgin_Tools::active( self::AIOS ) || ! GuardNgin_Tools::active( self::PLUGINS[ $slug ]['file'] ) || $note['left'] < time() - self::DAYS * DAY_IN_SECONDS ) {
				self::note( $slug, array( 'left' => 0 ) ); // A person has changed something since. What they switch on later stays.
				continue;
			}
			$aios = GuardNgin_Standard::profile( 'aios' );
			if ( '' !== $aios::ready() || '' !== $aios::needed() || ! self::note( $slug, array( 'left' => 0 ) ) ) {
				return;
			}
			self::$s = array( 'stage' => 'back_rest', 'undo' => true, 'rest' => true, 'on' => false, 'left' => 0, 'time' => time(), 'at' => 0, 'tries' => 0, 'end' => 0, 'n' => 0, 'why' => '', 'half' => false, 'was' => array(), 'test' => array(), 'from' => $note['time'] ) + $note;
			self::begin();
			return;
		}
	}

	// ---------------------------------------------------------------- Steps.

	/** The timer: do the next step. */
	public static function go_on() {
		if ( GuardNgin_Runner::readonly() || ! self::is_open() ) {
			return;
		}
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || empty( $_SERVER['SERVER_SOFTWARE'] ) ) {
			self::soon(); // From the command line nobody knows what PHP loads first. The website is asked itself.
			return;
		}
		GuardNgin_Schedule::wake(); // lane quiet-wait
		if ( GuardNgin_Cache_Swap::holds() || ( self::holds() && GuardNgin_Clean::is_on() ) || GuardNgin_Way_Home::is_updating() /* join 160 */ ) {
			self::soon( MINUTE_IN_SECONDS ); // Each of them tests the website, and would take the change of the other for its own fault.
			return;
		}
		if ( ! GuardNgin_Schedule::may( self::HOOK ) ) {
			return;
		}
		$lock = GuardNgin_Lock::take();
		if ( ! $lock ) {
			self::soon( 20 );
			return;
		}
		if ( ! GuardNgin_Pace::settle() ) { // join 160: the website still rests from the last question.
			GuardNgin_Lock::give( $lock );
			GuardNgin_Schedule::follow();
			self::soon( (int) ceil( GuardNgin_Pace::wait() ) );
			return;
		}
		try {
			self::$s = self::state( true );
			if ( ! self::$s || self::$s['end'] ) {
				return;
			}
			self::soon( self::AGAIN ); // First the timer, then the work: PHP can be killed in it.
			if ( self::$s['at'] && ++self::$s['tries'] >= self::TRIES ) {
				self::$s['tries'] = 0;
				self::bad( 'PHP stopped several times in the same step.' );
			}
			self::$s['at'] = time();
			if ( ! self::save() ) {
				return;
			}
			$wait = 0;
			GuardNgin_Events::own(
				static function () use ( &$wait ) {
					$wait = self::step();
				},
				'security plugin'
			);
			if ( GuardNgin_Plugin_List::gone() ) {
				wp_clear_scheduled_hook( self::HOOK ); // Somebody has switched GuardNgin off. See release().
				return;
			}
			self::$s['at']    = 0;
			self::$s['tries'] = 0;
			self::save();
			if ( ! self::$s['end'] ) {
				self::soon( $wait );
				return;
			}
			wp_clear_scheduled_hook( self::HOOK );
			self::after();
		} finally {
			GuardNgin_Lock::give( $lock );
			GuardNgin_Schedule::wake(); // lane quiet-wait
		}
	}

	/**
	 * One step.
	 *
	 * @return int Seconds until the next one.
	 */
	private static function step() {
		$stage = self::$s['stage'];
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		GuardNgin_Runner::load( 'security' );
		GuardNgin_Runner::load( 'php' );
		GuardNgin_Standard::profile( 'firewall' ); // It brings the settings of All-In-One Security along.
		try {
			$next = call_user_func( array( __CLASS__, 'do_' . $stage ) );
		} catch ( Throwable $e ) {
			$next = ++self::$s['n'] < self::TRIES ? 10 : self::bad( 'It stopped with an error: ' . rtrim( GuardNgin_Text::short( $e->getMessage() ), '. ' ) . '.' );
		}
		if ( is_int( $next ) ) {
			return $next;
		}
		if ( $next !== $stage ) {
			self::$s['stage'] = $next;
			self::$s['n']     = 0;
			self::$s['test']  = array();
		}
		return 0;
	}

	/**
	 * It does not work here. Forward: the old plugin stays or comes back. On the way back: go on with the next part, there is nothing better.
	 *
	 * @param string $why Sentence.
	 * @return string The next step.
	 */
	private static function bad( $why ) {
		$stage           = self::$s['stage'];
		self::$s['why']  = trim( self::$s['why'] . ' ' . $why );
		self::$s['n']    = 0;
		self::$s['test'] = array();
		if ( in_array( $stage, array( 'look', 'files' ), true ) ) {
			return self::$s['stage'] = 'nothing'; // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments
		}
		if ( 0 !== strpos( $stage, 'back' ) ) {
			return self::$s['stage'] = 'back'; // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments
		}
		self::$s['half'] = true;
		// Without the old firewall the new one stays: do_back_aios() asks that itself.
		$next = array( 'back' => 'back_on', 'back_on' => 'back_line', 'back_line' => 'back_wait', 'back_wait' => 'back_test', 'back_rest' => 'back_end', 'back_aios' => 'back_test', 'back_test' => 'back_end' );
		return self::$s['stage'] = isset( $next[ $stage ] ) ? $next[ $stage ] : 'back_end'; // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments
	}

	/**
	 * The same question again in some seconds, but not for ever.
	 *
	 * @param string $why When it stays so.
	 * @return int|string
	 */
	private static function again( $why ) {
		return ++self::$s['n'] < 2 * self::TRIES ? 15 : self::bad( $why );
	}

	/**
	 * Test the pages, as far as the time goes.
	 *
	 * @param array|null $was Before. Null = find it out.
	 * @return array|string|null See GuardNgin_Page_Test::go().
	 */
	private static function test( $was ) {
		if ( ! self::$s['test'] ) {
			self::$s['test'] = GuardNgin_Page_Test::start( $was );
			$form            = null === $was || ! empty( $was['form']['good'] ) ? self::form() : '';
			if ( '' !== $form ) {
				self::$s['test']['asks'][] = array( 'form', $form, 'plain' );
			}
		}
		return GuardNgin_Page_Test::go( self::$s['test'] );
	}

	/**
	 * A page with a form for visitors.
	 *
	 * @return string Address. Empty = none was found.
	 */
	private static function form() {
		global $wpdb;
		$like = array( '%contact-form-7%', '%et_pb_contact_form%', '%wpforms%', '%gravityform%', '%fluentform%', '%forminator_form%', '%ninja_form%' );
		$id   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_password = '' AND post_type = 'page' AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID LIMIT 1", $like ) );
		return $id ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Path of the file of All-In-One Security that runs first.
	 *
	 * @return string
	 */
	private static function boot() {
		return wp_normalize_path( GuardNgin_Check_Security::roots()[0] . 'aios-bootstrap.php' );
	}

	/**
	 * Path of the file that PHP loads before every page.
	 *
	 * @param array $is Answer of GuardNgin_Check_Php::ask().
	 * @return string Empty = none.
	 */
	private static function first( $is ) {
		$file = wp_normalize_path( (string) $is['prepend'] );
		return 'none' === strtolower( $file ) ? '' : $file;
	}

	/**
	 * Is the firewall of All-In-One Security at work?
	 *
	 * @param bool $first Must it run before every page?
	 * @return true|string|null Null = no answer. Else what is wrong.
	 */
	private static function proof( $first ) {
		$is = GuardNgin_Check_Php::ask( 8 );
		if ( ! array_key_exists( 'prepend', $is ) ) {
			return null;
		}
		if ( $first && self::first( $is ) !== self::boot() ) {
			return 'PHP does not load the firewall of All-In-One Security before the pages.';
		}
		$code = self::robot();
		if ( 403 === $code && 403 !== self::$s['probe'] ) {
			return true;
		}
		if ( ! $code ) {
			return null;
		}
		// Somebody else refused it already before, so this answer says nothing. What PHP loads first does.
		return 403 === self::$s['probe'] && $first ? true : 'The firewall of All-In-One Security did not refuse a bad robot' . ( 403 === $code ? ', or somebody else did it first' : '' ) . ', so nobody knows whether it works.';
	}

	/**
	 * Visit the home page as a bad robot.
	 *
	 * @return int Code of the answer, 0 = none.
	 */
	private static function robot() {
		return (int) self::visit()['code'];
	}

	/** The same. @return array code, body. */
	private static function visit() {
		return GuardNgin_Tools::get( add_query_arg( 'guardngin', wp_rand(), home_url( '/' ) ), array( 'own_time' => true /* join 160 */, 'timeout' => GuardNgin_Pace::is_slow() ? GuardNgin_Pace::MOST : 8, 'redirection' => 0, 'user-agent' => self::ROBOT ) );
	}

	/**
	 * Is the firewall of All-In-One Security loaded before every page, as its settings files say?
	 *
	 * @return bool
	 */
	private static function is_first() {
		return in_array( self::boot(), array_map( 'wp_normalize_path', array_keys( GuardNgin_Check_Security::prepends() ) ), true );
	}

	/**
	 * Is this plugin on? The database knows it best.
	 *
	 * @param string $file Plugin.
	 * @return bool
	 */
	private static function on( $file ) {
		return GuardNgin_Plugin_List::has( $file ) ?? GuardNgin_Tools::active( $file );
	}

	/** The plugin that goes. @return array */
	private static function old() {
		return self::PLUGINS[ self::$s['slug'] ];
	}

	/** For the tests: a place where PHP can be killed. @param string $name Name. */
	private static function here( $name ) {
		self::$here && call_user_func( self::$here, $name );
	}

	/**
	 * How is everything now?
	 *
	 * @return string|int
	 */
	private static function do_look() {
		$old = self::old();
		$why = self::on( $old['file'] ) ? self::no( self::$s['slug'] ) : $old['name'] . ' is off already.';
		if ( '' !== $why ) {
			return self::bad( $why );
		}
		if ( ! self::$s['was'] ) {
			$is = self::test( null );
			if ( ! is_array( $is ) ) {
				return null === $is ? 5 : self::bad( $is );
			}
			self::$s['was'] = $is;
		}
		$php = GuardNgin_Check_Php::ask( 8 );
		if ( ! array_key_exists( 'prepend', $php ) ) {
			return self::again( 'The website gave no answer.' );
		}
		if ( null === $php['prepend'] && 'wordfence' === self::$s['slug'] ) {
			return self::bad( 'The hosting company does not let PHP say which file runs before every page, so nobody knows whether its firewall does.' );
		}
		self::$s['on']    = self::on( self::AIOS );
		self::$s['first'] = self::$s['on'] && self::is_first() && self::boot() === self::first( $php );
		self::$s['boot']  = self::$s['first'] ? GuardNgin_Htaccess::read( self::boot() ) : null;
		self::$s['every'] = max( 60, isset( $php['every'] ) ? (int) $php['every'] : 300 );
		$first            = self::first( $php );
		$is               = self::visit();
		self::$s['probe'] = self::$s['on'] && '' === trim( $is['body'] ) ? 0 : (int) $is['code']; // All-In-One Security itself answers with an empty page.
		if ( '' !== $first && self::boot() !== $first ) {
			if ( 'Wordfence' !== $old['name'] || 'Wordfence' !== GuardNgin_Check_Security::firewall_of( $first ) ) {
				return self::bad( 'Another file runs before every page, and GuardNgin does not change that one: ' . basename( $first ) . '.' );
			}
			self::$s['early'] = $first;
			if ( self::is_first() ) {
				return self::bad( 'Two firewalls have a line in the settings of PHP, and nobody knows which one a page gets.' );
			}
		} elseif ( '' !== $first && is_string( self::$s['boot'] ) && 'Wordfence' === $old['name'] && preg_match( "~include_once\('([^']+/wordfence-waf\.php)'\)~", self::$s['boot'], $m ) ) {
			self::$s['early'] = $m[1]; // All-In-One Security loads it already.
		}
		if ( '' !== self::$s['early'] && self::$s['every'] > HOUR_IN_SECONDS ) {
			return self::bad( 'PHP reads its settings only every ' . round( self::$s['every'] / HOUR_IN_SECONDS, 1 ) . ' hours here, and a page would wait so long for the change of the firewall.' );
		}
		if ( '' !== self::$s['early'] ) {
			// All this would stop the early firewall of All-In-One Security later.
			$why  = GuardNgin_Standard_Firewall::second();
			$more = GuardNgin_Standard_Firewall::strangers();
			if ( $why || ! self::is_early( self::$s['early'] ) ) {
				return self::bad( $why ? $why : 'The path of its firewall has a character that GuardNgin cannot write.' );
			}
			if ( $more && ! self::$s['first'] ) {
				return self::bad( 'Its firewall also runs before PHP files that are not from WordPress: ' . GuardNgin_Tools::join( $more, 5 ) . '. The one of All-In-One Security can refuse what these files get, so a person has to try them.' );
			}
		}
		if ( '' !== self::$s['early'] && self::boot() !== $first ) {
			$left = array_diff( self::named(), array_keys( self::blocks() ) );
			if ( ! self::named() || $left ) {
				return self::bad( 'The firewall of Wordfence runs before every page, and GuardNgin cannot take its line out' . ( $left ? ' of ' . implode( ', ', array_map( 'basename', $left ) ) : ': it is in no settings file of the public folder' ) . '.' );
			}
		}
		return 'install';
	}

	/**
	 * Settings files of the public folder that name the old early firewall.
	 *
	 * @return string[] Paths.
	 */
	private static function named() {
		$out = array();
		foreach ( GuardNgin_Check_Security::roots() as $dir ) {
			foreach ( array_keys( self::LINES ) as $name ) {
				if ( preg_match( '~^(?![ \t]*[;#])[^\r\n]*wordfence-waf\.php~m', (string) GuardNgin_Sight::text( $dir . $name ) ) ) {
					$out[] = $dir . $name;
				}
			}
		}
		return $out;
	}

	/**
	 * The lines of Wordfence in those files, when GuardNgin can take them out.
	 *
	 * @return array Path => lines, and what stays in their place: nobody may read .user.ini as long as there is one.
	 */
	private static function blocks() {
		$out = array();
		foreach ( GuardNgin_Check_Security::roots() as $dir ) {
			foreach ( self::LINES as $name => $rule ) {
				$text = GuardNgin_Htaccess::read( $dir . $name );
				if ( ! is_string( $text ) || ! preg_match( $rule, $text, $m ) || ! wp_is_writable( $dir . $name ) || preg_match( '~^(?![ \t]*[;#])[^\r\n]*wordfence-waf\.php~m', str_replace( $m[0], '', $text ) ) ) {
					continue;
				}
				$deny                 = '.htaccess' === $name && preg_match( '~<Files "?\.user\.ini"?>.*?</Files>~s', $m[0], $f ) ? "\n# Nobody may read the settings of PHP.\n" . $f[0] . "\n" : '';
				$out[ $dir . $name ] = array( $m[0], $deny );
			}
		}
		return $out;
	}

	/**
	 * All-In-One Security comes, beside the old one.
	 *
	 * @return string|int
	 */
	private static function do_install() {
		if ( GuardNgin_Lock::fresh( GuardNgin_Standard_Timer::TRIAL ) ) {
			return 60; // PHP was killed in the installation: GuardNgin_Standard_Timer switches it off again, then once more from the beginning.
		}
		if ( self::on( self::AIOS ) ) {
			return 'set';
		}
		$r = GuardNgin_Standard_Install::install( 'aios', true, true );
		self::here( 'installed' );
		return $r['ok'] ? 'set' : self::bad( $r['message'] );
	}

	/**
	 * Start a part of the standard settings once, and wait for its end. It has a timer of its own.
	 *
	 * @param string $fix Fix of GuardNgin_Standard.
	 * @return bool Is it over?
	 */
	private static function part( $fix ) {
		if ( GuardNgin_Standard::busy() ) {
			return false;
		}
		if ( empty( self::$s['ran'][ $fix ] ) ) {
			// The early firewall is no new decision here: one runs before every page already, or GuardNgin has set the plugin up.
			$r = GuardNgin_Standard::run( $fix, 'standard-firewall' !== $fix );
			if ( empty( $r['half'] ) ) {
				self::$s['ran'][ $fix ] = $r['message'];
			} else {
				self::$s['ran'][ $fix ] = 'It did not come to its end.';
				return false;
			}
		}
		return ! GuardNgin_Standard::busy();
	}

	/**
	 * It is set up like on every website. Its 6G rules must be on.
	 *
	 * @return string|int
	 */
	private static function do_set() {
		if ( ! self::on( self::AIOS ) ) {
			return self::bad( 'All-In-One Security was switched off meanwhile.' );
		}
		if ( ! self::part( 'standard-aios' ) ) {
			return 20;
		}
		self::here( 'set' );
		$is = GuardNgin_Standard_Aios::read( array( 'enable_6g_firewall', 'fw_6g_block_agents' ) );
		return empty( $is['enable_6g_firewall'] ) || empty( $is['fw_6g_block_agents'] ) ? self::bad( 'The 6G firewall of All-In-One Security is not on. ' . self::$s['ran']['standard-aios'] ) : 'fire';
	}

	/**
	 * Its firewall runs, and before every page when the old one does that.
	 *
	 * @return string|int
	 */
	private static function do_fire() {
		if ( ! self::part( 'standard-firewall' ) ) {
			return 20;
		}
		self::here( 'fire' );
		$first = self::is_first();
		if ( '' !== self::$s['early'] && ! $first ) {
			return self::bad( 'The firewall of ' . self::old()['name'] . ' runs before every page, and the one of All-In-One Security could not do that here. ' . self::$s['ran']['standard-firewall'] );
		}
		$is = self::proof( $first );
		if ( true !== $is ) {
			return self::again( null === $is ? 'The website gave no answer.' : $is );
		}
		// The old one is not touched before the pages, the login page and the forms are as before with the new one.
		$r = self::test( self::$s['was'] );
		if ( '' !== $r ) {
			return null === $r ? 5 : self::bad( $r );
		}
		return 'wordfence' === self::$s['slug'] && self::blocks() ? 'line' : ( '' === self::$s['early'] ? 'off' : 'alone' );
	}

	/**
	 * The lines that load the old firewall go.
	 *
	 * @return string|int
	 */
	private static function do_line() {
		$first = self::is_first();
		if ( '' !== self::$s['early'] && ( ! $first || ! GuardNgin_Standard_Firewall::has( self::$s['early'] ) ) ) {
			return self::bad( 'The file of All-In-One Security that runs first was changed meanwhile.' );
		}
		foreach ( self::blocks() as $file => $pair ) {
			if ( 0 === strpos( $pair[1], "\n" ) && ! GuardNgin_Sight::is_file( dirname( $file ) . '/.user.ini' ) ) {
				$pair[1] = '';
			}
			self::$s['pairs'][ $file ] = $pair;
			self::$s['until']          = (int) GuardNgin_Htaccess::now() + self::$s['every'] + 10;
			if ( ! self::save() ) {
				return self::again( 'The database did not keep a note of GuardNgin.' );
			}
			self::here( 'line' );
			$was = GuardNgin_Htaccess::read( $file );
			$new = str_replace( $pair[0], $pair[1], (string) $was );
			if ( ! GuardNgin_Htaccess::put( $file, '' === trim( $new ) ? null : $new, $was ) ) {
				return self::again( 'The line of Wordfence could not be taken out of ' . basename( $file ) . '.' );
			}
		}
		self::$s['until'] = (int) GuardNgin_Htaccess::now() + self::$s['every'] + 10;
		return 'wait';
	}

	/**
	 * Every process of PHP has its own memory of .user.ini. One good answer says nothing about the others, so the whole time has to pass.
	 *
	 * @return int 0 = it is over.
	 */
	private static function left() {
		return (int) max( 0, min( MINUTE_IN_SECONDS, self::$s['until'] - (int) GuardNgin_Htaccess::now() ) );
	}

	/**
	 * Wait, then ask what PHP loads.
	 *
	 * @return string|int
	 */
	private static function do_wait() {
		if ( self::left() ) {
			return self::left();
		}
		$is = GuardNgin_Check_Php::ask( 8 );
		if ( ! array_key_exists( 'prepend', $is ) ) {
			return self::again( 'The website gave no answer.' );
		}
		if ( 'wordfence-waf.php' === basename( self::first( $is ) ) ) {
			return self::again( 'PHP still loads the firewall of Wordfence first.' );
		}
		return '' === self::$s['early'] ? 'off' : 'alone';
	}

	/**
	 * The file of All-In-One Security without the one of Wordfence.
	 *
	 * @return string|int
	 */
	private static function do_alone() {
		if ( self::named() ) {
			return self::bad( 'The line of Wordfence is back in ' . basename( self::named()[0] ) . '.' );
		}
		if ( ! GuardNgin_Standard_Firewall::with( '' ) ) {
			return self::again( 'The file aios-bootstrap.php could not be written.' );
		}
		self::here( 'alone' );
		return 'off';
	}

	/**
	 * The old plugin goes off. Right before that the new firewall has to prove itself again.
	 *
	 * @return string|int
	 */
	private static function do_off() {
		$old = self::old();
		$is  = self::proof( self::is_first() || '' !== self::$s['early'] );
		if ( true !== $is ) {
			return self::again( null === $is ? 'The website gave no answer.' : $is );
		}
		$file = GuardNgin_Headers::file();
		$text = isset( $old['lines'] ) && ! GuardNgin_Htaccess::is_nginx() ? GuardNgin_Htaccess::read( $file ) : null;
		if ( is_string( $text ) && preg_match_all( $old['lines'], $text, $m ) ) {
			// It would be there for ever without the plugin. All-In-One Security and GuardNgin have rules of their own.
			self::$s['lines'] = implode( '', $m[0] );
			if ( ! self::save() || ! GuardNgin_Htaccess::put( $file, preg_replace( $old['lines'], '', $text ), $text ) ) {
				return self::again( 'The lines of ' . $old['name'] . ' could not be taken out of .htaccess.' );
			}
		}
		self::here( 'off' );
		if ( self::on( $old['file'] ) ) {
			// Silent: Wordfence sends an email when it hears it, and says that its firewall is off.
			$is = self::change(
				false,
				static function () use ( $old ) {
					GuardNgin_Watch::turns( $old['file'], false ); // join 160: no hook says it.
					deactivate_plugins( $old['file'], true );
				}
			);
			if ( '' !== $is ) {
				return self::bad( $is );
			}
			GuardNgin_Watch::plugin_off( $old['file'] );
		}
		return 'test';
	}

	/**
	 * Switch the old plugin on or off, and look in the database whether it is so.
	 *
	 * @param bool     $on Is it on after that?
	 * @param callable $do See GuardNgin_Plugin_List::change().
	 * @return string Empty = it is so.
	 */
	private static function change( $on, $do ) {
		$name = self::old()['name'];
		for ( $n = 0; $n < self::TRIES; $n++ ) {
			$is = GuardNgin_Plugin_List::change( $do, $on );
			if ( GuardNgin_Plugin_List::has( self::old()['file'] ) === $on ) {
				return '';
			}
			if ( $is['stop'] || is_wp_error( $is['r'] ) ) {
				break;
			}
		}
		return $name . ' could not be switched ' . ( $on ? 'on' : 'off' ) . '. ' . ( $is['stop'] ? $is['stop'] : ( is_wp_error( $is['r'] ) ? GuardNgin_Text::short( wp_strip_all_tags( $is['r']->get_error_message() ) ) : '' ) );
	}

	/**
	 * The website without the old one.
	 *
	 * @return string|int
	 */
	private static function do_test() {
		if ( self::on( self::old()['file'] ) ) {
			return self::bad( 'Somebody switched ' . self::old()['name'] . ' on again meanwhile.' );
		}
		$r = self::test( self::$s['was'] );
		if ( '' !== $r ) {
			return null === $r ? 5 : self::bad( $r );
		}
		$is = self::proof( self::is_first() || '' !== self::$s['early'] );
		return true === $is ? 'file' : self::again( null === $is ? 'The website gave no answer.' : $is );
	}

	/**
	 * Files of the old plugin outside its own folder. Nothing asks for them any more, and their content is in the note first.
	 *
	 * @return string|int
	 */
	private static function do_file() {
		foreach ( self::files() as $key => $path ) {
			$text = GuardNgin_Htaccess::read( $path );
			if ( ! is_string( $text ) || self::PLACE === $text ) {
				continue;
			}
			if ( 'waf' === $key && ! preg_match( '~wordfence/waf/bootstrap\.php~', $text ) ) {
				continue; // Not the file that Wordfence writes. An unknown file stays.
			}
			self::$s[ $key ] = $text;
			if ( ! self::save() ) {
				return self::again( 'The database did not keep a copy of ' . basename( $path ) . '.' );
			}
			self::here( 'file' );
			if ( ! GuardNgin_Htaccess::put( $path, 'waf' === $key && self::is_named( $path ) ? self::PLACE : null, $text ) ) {
				return self::again( 'The file ' . basename( $path ) . ' could not be deleted.' );
			}
			function_exists( 'opcache_invalidate' ) && opcache_invalidate( $path, true );
		}
		return 'done';
	}

	/**
	 * Those files.
	 *
	 * @return array Part of the state => path.
	 */
	private static function files() {
		$out = isset( self::old()['shim'] ) ? array( 'shim' => WPMU_PLUGIN_DIR . '/' . self::old()['shim'] ) : array();
		return 'wordfence' === self::$s['slug'] ? array( 'waf' => self::is_early( self::$s['early'] ) ? self::$s['early'] : GuardNgin_Check_Security::roots()[0] . 'wordfence-waf.php' ) : $out;
	}

	/**
	 * Does a settings file in another folder still name it? Then PHP stops there without it.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private static function is_named( $path ) {
		foreach ( array_merge( array( dirname( $path ) . '/' ), GuardNgin_Check_Security::roots() ) as $dir ) {
			foreach ( array( '', '*/', '*/*/' ) as $deep ) {
				foreach ( array_keys( self::LINES ) as $name ) {
					foreach ( GuardNgin_Sight::glob( $dir . $deep . $name ) as $file ) {
						if ( false !== strpos( (string) GuardNgin_Sight::text( $file ), basename( $path ) ) ) {
							return true;
						}
					}
				}
			}
		}
		return false;
	}

	/**
	 * What was the same before and after? What could not be compared is not called fine.
	 *
	 * @return string
	 */
	private static function tested() {
		$was  = self::$s['was'];
		$good = static function ( $name ) use ( $was ) {
			return ! empty( $was[ $name ]['good'] );
		};
		$form = $good( 'form' ) && ! empty( $was['form']['forms'] );
		$out  = 'Opened before and after, and the same: ' . GuardNgin_Tools::join( array_merge( array( 'the home page' ), $good( 'login' ) ? array( 'the login page' ) : array(), $form ? array( 'a page with a form' ) : array() ) ) . '.';
		$out .= $good( 'login' ) ? '' : ' The login page gave no good answer before the change already, so it was not compared.';
		return $out . ( $form ? ' The form itself was not sent.' : ( $good( 'form' ) || ! isset( $was['form'] ) ? ' No page with a form was found, so no form was tested.' : ' The page with a form gave no good answer before the change already, so it was not compared.' ) );
	}

	/** Done. @return string */
	private static function do_done() {
		$s    = self::$s;
		$name = self::old()['name'];
		unset( $s['test'], $s['stage'], $s['end'], $s['ok'] );
		if ( ! self::note( $s['slug'], array( 'done' => time(), 'back' => 0, 'asked' => 0 ) + $s ) ) {
			return self::again( 'The database did not keep the note for Undo.' );
		}
		self::here( 'done' );
		$stays = 'solid-security' === $s['slug'] || 'sucuri' === $s['slug'] || 'defender' === $s['slug'] ? ' What ' . $name . ' has closed in wp-config.php and in the folders of WordPress stays closed.' : '';
		self::over( true, 'All-In-One Security has the place of ' . $name . ' now. Its firewall is on and tested' . ( self::is_first() ? ', and it runs before every page' : '' ) . '. ' . self::tested() . $stays . ' The files and the data of ' . $name . ' go next, with a copy.' );
		return 'done';
	}

	// ---------------------------------------------------------------- The way back.

	/**
	 * Undo: the files and the data of the plugin come back first.
	 *
	 * @return string|int
	 */
	private static function do_files() {
		$slug = self::$s['slug'];
		if ( GuardNgin_Sight::is_file( WP_PLUGIN_DIR . '/' . self::old()['file'] ) && ! GuardNgin_Clean::runs( $slug ) && ! GuardNgin_Cache_Only::comes() /* lane cache-only */ ) {
			return 'back';
		}
		if ( self::$s['time'] < time() - self::FILES * HOUR_IN_SECONDS ) {
			return self::bad( 'The files of the plugin did not come back from the copy.' );
		}
		if ( GuardNgin_Cache_Only::comes() ) { // lane cache-only
			return 30;
		}
		if ( GuardNgin_Clean::runs( $slug ) && ! empty( self::$s['ran']['files'] ) ) {
			return 30;
		}
		foreach ( array_reverse( GuardNgin_Fixes::log() ) as $line ) {
			if ( GuardNgin_Clean_List::FIX . $slug === $line['fix'] && ! $line['undone'] && isset( $line['new']['job'] ) ) {
				self::$s['ran']['files'] = 1;
				self::save();
				$r = GuardNgin_Clean::undo( $line );
				$r['ok'] && empty( $r['runs'] ) && GuardNgin_Fixes::taken_back( $line['key'] );
				return $r['ok'] ? 20 : self::again( $r['message'] );
			}
		}
		return self::again( 'There is no copy of the plugin any more.' );
	}

	/**
	 * First its files outside of its folder: something may ask for them.
	 *
	 * @return string|int
	 */
	private static function do_back() {
		if ( GuardNgin_Standard::busy() ) {
			return 20;
		}
		if ( self::$s['undo'] && ! self::$s['seen'] ) {
			// The pages of the day of the change can be very old. Undo compares with the ones of now.
			$is = self::test( null );
			if ( null === $is ) {
				return 5;
			}
			self::$s['seen'] = true;
			self::$s['was']  = is_array( $is ) ? $is : array();
			self::$s['why']  = is_array( $is ) ? self::$s['why'] : trim( self::$s['why'] . ' The home page was not good before Undo already, so the pages were not compared.' );
			self::$s['test'] = array();
			return 0;
		}
		foreach ( self::files() as $key => $path ) {
			$is = GuardNgin_Htaccess::read( $path );
			if ( is_string( self::$s[ $key ] ) && $is !== self::$s[ $key ] && ( null === $is || self::PLACE === $is ) && ! GuardNgin_Htaccess::put( $path, self::$s[ $key ], $is ) ) {
				return self::again( 'The file ' . basename( $path ) . ' could not be put back.' );
			}
			function_exists( 'opcache_invalidate' ) && opcache_invalidate( $path, true );
		}
		self::here( 'back' );
		return 'back_on';
	}

	/**
	 * The old plugin is on again. All-In-One Security still is.
	 *
	 * @return string|int
	 */
	private static function do_back_on() {
		$old = self::old();
		if ( ! self::on( $old['file'] ) ) {
			$is = self::change(
				true,
				static function () use ( $old ) {
					GuardNgin_Watch::turns( $old['file'], true ); // join 160
					return activate_plugin( $old['file'], '', false, true );
				}
			);
			if ( '' !== $is ) {
				return self::bad( $is );
			}
			GuardNgin_Watch::plugin_on( $old['file'] );
		}
		self::here( 'back_on' );
		if ( '' !== self::$s['lines'] && isset( $old['lines'] ) && '' === trim( (string) preg_replace( $old['lines'], '', self::$s['lines'] ) ) ) {
			$file = GuardNgin_Headers::file();
			$text = (string) GuardNgin_Htaccess::read( $file );
			if ( ! preg_match( $old['lines'], $text ) && ! GuardNgin_Htaccess::put( $file, self::$s['lines'] . $text, '' === $text ? null : $text ) ) {
				return self::again( 'The lines of ' . $old['name'] . ' could not be put back into .htaccess.' );
			}
		}
		return 'back_line';
	}

	/**
	 * The lines of the old firewall come back. They stand after the ones of All-In-One Security, and the last one counts. Until every
	 * process of PHP has read it, the file of All-In-One Security loads both.
	 *
	 * @return string|int
	 */
	private static function do_back_line() {
		if ( ! self::$s['pairs'] && '' !== self::$s['early'] && self::is_first() ) {
			self::$s['pairs'] = self::blocks(); // They are still there, but before the ones of All-In-One Security, so they do not count.
		}
		if ( ! self::$s['pairs'] ) {
			return 'back_aios';
		}
		if ( ! self::on( self::old()['file'] ) ) {
			return self::bad( 'Its firewall stays off without the plugin.' );
		}
		if ( '' !== self::$s['early'] && self::is_first() && ! GuardNgin_Standard_Firewall::with( self::$s['early'] ) ) {
			return self::again( 'The file aios-bootstrap.php could not be written.' );
		}
		self::here( 'back_both' );
		foreach ( self::$s['pairs'] as $file => $pair ) {
			if ( ! self::is_place( $file, $pair ) ) {
				continue;
			}
			$was = GuardNgin_Htaccess::read( $file );
			if ( false === $was ) {
				return self::again( 'The file ' . basename( $file ) . ' could not be read.' );
			}
			$new = (string) $was;
			$at  = strpos( $new, trim( $pair[0] ) );
			$old = false !== $at && preg_match( '~^[^;#\r\n]*aios-bootstrap\.php~m', substr( $new, $at ) );
			if ( false === $at || $old ) {
				$new = $old ? str_replace( $pair[0], $pair[1], $new ) : $new;
				$new = '' !== $pair[1] && false !== strpos( $new, $pair[1] ) ? str_replace( $pair[1], '', $new ) : $new;
				$new = rtrim( $new, "\r\n" ) . ( '' === trim( $new ) ? '' : "\n\n" ) . ltrim( $pair[0], "\r\n" );
				self::$s['until'] = (int) GuardNgin_Htaccess::now() + self::$s['every'] + 10;
				if ( ! self::save() || ! GuardNgin_Htaccess::put( $file, $new, $was ) ) {
					return self::again( 'The line of Wordfence could not be put back into ' . basename( $file ) . '.' );
				}
			}
			self::here( 'back_line' );
		}
		self::$s['until'] = (int) GuardNgin_Htaccess::now() + self::$s['every'] + 10;
		return 'back_wait';
	}

	/**
	 * Is this a settings file of the public folder, and are these the lines of Wordfence?
	 *
	 * @param string $file Path.
	 * @param array  $pair See blocks().
	 * @return bool
	 */
	private static function is_place( $file, $pair ) {
		$rule = isset( self::LINES[ basename( $file ) ] ) ? self::LINES[ basename( $file ) ] : '';
		$dir  = substr( $file, 0, -strlen( basename( $file ) ) );
		return '' !== $rule && in_array( $dir, GuardNgin_Check_Security::roots(), true ) && is_array( $pair ) && isset( $pair[0], $pair[1] ) && '' === trim( (string) preg_replace( $rule, '', $pair[0], 1 ) );
	}

	/**
	 * PHP loads the old firewall first again, in every process.
	 *
	 * @return string|int
	 */
	private static function do_back_wait() {
		if ( self::left() ) {
			return self::left();
		}
		if ( '' === self::$s['early'] ) {
			return 'back_aios';
		}
		$is = GuardNgin_Check_Php::ask( 8 );
		if ( ! array_key_exists( 'prepend', $is ) ) {
			return self::again( 'The website gave no answer on the way back.' );
		}
		return self::first( $is ) === self::$s['early'] ? 'back_aios' : self::again( 'PHP does not load the firewall of Wordfence first, so the one of All-In-One Security stays.' );
	}

	/**
	 * Only the rest of an Undo: how are the pages now?
	 *
	 * @return string|int
	 */
	private static function do_back_rest() {
		$is = self::test( null );
		if ( ! is_array( $is ) ) {
			return null === $is ? 5 : self::bad( $is . ' So All-In-One Security stays on for now.' );
		}
		self::$s['was'] = $is;
		return 'back_aios';
	}

	/**
	 * All-In-One Security as it was before. Never without the old one.
	 *
	 * @return string|int
	 */
	private static function do_back_aios() {
		if ( ! self::on( self::old()['file'] ) ) {
			return self::bad( 'So All-In-One Security stays.' );
		}
		if ( ! self::on( self::AIOS ) ) {
			return 'back_test';
		}
		if ( GuardNgin_Standard::busy() ) {
			return 20;
		}
		if ( self::$s['first'] ) {
			$is = GuardNgin_Htaccess::read( self::boot() );
			if ( is_string( self::$s['boot'] ) && $is !== self::$s['boot'] && ! GuardNgin_Htaccess::put( self::boot(), self::$s['boot'], $is ) ) {
				return self::again( 'The file aios-bootstrap.php could not be put back.' );
			}
		} elseif ( self::is_first() ) {
			GuardNgin_Standard_Firewall::write( array( 'early' => '' ) );
			GuardNgin_Standard::saw( 'firewall', array( 'early' => '' ) );
		}
		self::here( 'back_aios' );
		if ( ! self::$s['on'] ) {
			$aios = GuardNgin_Standard::profile( 'aios' );
			if ( '' === $aios::ready() && 'login' === $aios::needed() ) {
				self::$s['left'] = time(); // See rest().
				return 'back_test';
			}
			$r = GuardNgin_Standard_Install::undo( 'aios' );
			if ( ! $r['ok'] ) {
				return self::bad( 'All-In-One Security is still on. ' . str_replace( ' Nothing was changed.', '', $r['message'] ) );
			}
		}
		return 'back_test';
	}

	/**
	 * Is the website as before?
	 *
	 * @return string|int
	 */
	private static function do_back_test() {
		$r = self::$s['was'] ? self::test( self::$s['was'] ) : '';
		return '' === $r ? 'back_end' : ( null === $r ? 5 : self::bad( 'After the way back: ' . $r . ' Look at the website now.' ) );
	}

	/** Back. @return string */
	private static function do_back_end() {
		$s    = self::$s;
		$name = self::old()['name'];
		$on   = self::on( self::old()['file'] );
		if ( $s['rest'] ) {
			$off = ! self::on( self::AIOS );
			$off || ! $s['left'] || self::note( $s['slug'], array( 'left' => $s['left'] ) ); // Somebody was faster, and the login address is there again.
			self::over( $off && ! $s['half'], trim( ( $off ? "All-In-One Security is off again. $name protects the website." : "All-In-One Security and $name are both on. One is enough: switch one of them off under Plugins." ) . ' ' . $s['why'] ) );
			return 'back_end';
		}
		if ( $s['undo'] ) {
			$on && self::note( $s['slug'], array( 'back' => time(), 'left' => $s['left'] ) );
			$s['why'] = trim( $s['why'] . ( $on && $s['left'] ? ' ' . self::next_step() : '' ) );
			self::over( $on && ! $s['half'], trim( ( $on ? "$name is back and switched on" . ( $s['pairs'] ? ', with its firewall' : '' ) . '.' : "$name is not on again." ) . ' ' . $s['why'] ) );
			return 'back_end';
		}
		self::over( false, trim( "$name stays: {$s['why']} " . ( $on ? ( $s['half'] ? "$name is on." : "$name is on, and the website is as before." ) : "$name is not on again. All-In-One Security protects the website." ) ) );
		return 'back_end';
	}

	/** Nothing was changed. @return string */
	private static function do_nothing() {
		$name = self::old()['name'];
		self::over( false, self::$s['undo'] ? "$name did not come back. " . self::$s['why'] . ' All-In-One Security protects the website.' : "$name stays. " . self::$s['why'] . ' Nothing was changed.' );
		return 'nothing';
	}

	/**
	 * The end, one way or the other.
	 *
	 * @param bool   $ok  Is it as wanted?
	 * @param string $say For History.
	 */
	private static function over( $ok, $say ) {
		$s       = self::$s;
		self::$s = array( 'end' => time(), 'ok' => $ok, 'why' => $say, 'slug' => $s['slug'], 'fix' => $s['fix'], 'by' => $s['by'], 'undo' => $s['undo'], 'time' => $s['time'], 'stage' => 'over' ) + self::blank();
		if ( $s['undo'] && ! $ok && self::can_undo( $s['from'] ) ) {
			GuardNgin_Fixes::not_back( $s['fix'], $s['from'] ); // join 160
		}
		// The title of an event is short. What to do next comes after the first sentence, and must not be cut off.
		$more = '';
		if ( $s['undo'] && strlen( $say ) > GuardNgin_Events::TITLE && preg_match( '~^(.+?\.)\s+(.+)$~s', $say, $m ) ) {
			list( , $say, $more ) = $m;
		}
		if ( GuardNgin_Events::has( 'fix', $s['fix'], $say, $s['time'] ) ) {
			return; // PHP was killed after this and before the state was saved.
		}
		if ( $s['undo'] ) {
			GuardNgin_Events::add( 'fix', $s['fix'], 'info', $say, array( 'ok' => $ok ) + ( '' === $more ? array() : array( 'message' => $more ) ) );
		} else {
			GuardNgin_Fixes::finish( $s['fix'], $ok, $say );
		}
		self::here( 'over' );
	}

	/**
	 * There is a state that GuardNgin did not write. It does nothing with it, puts an ended one in its place, and says it once.
	 *
	 * @return bool Was there one?
	 */
	private static function refuse() {
		if ( ! GuardNgin_Sealed::is_strange( self::STATE ) || GuardNgin_Runner::readonly() ) {
			return false;
		}
		wp_clear_scheduled_hook( self::HOOK );
		$say     = 'GuardNgin found a note about a change of the security plugin in the database that it did not write. It did nothing with it.';
		self::$s = array( 'stage' => 'over', 'end' => time(), 'refused' => time(), 'why' => $say, 'slug' => array_keys( self::PLUGINS )[0] ) + self::blank();
		self::save();
		$log = GuardNgin_Fixes::log();
		foreach ( array( self::FIX, self::ASK ) as $fix ) {
			$line = array_values( wp_list_filter( $log, array( 'fix' => $fix ) ) );
			$line = end( $line );
			if ( $line && $line['ok'] && ! $line['undone'] && null === $line['old'] ) {
				GuardNgin_Fixes::finish( $fix, false, $say ); // A change was at work.
				return true;
			}
		}
		GuardNgin_Events::add( 'guard', self::ID, 'info', $say );
		return true;
	}

	/** After the end: the points are right at once, and the files of the old plugin go the same day. The caller has the lock. */
	private static function after() {
		$s   = self::$s;
		$all = GuardNgin_Lock::fresh( GuardNgin_Runner::RESULTS );
		if ( $s['ok'] && ! $s['undo'] && self::handed( $s['slug'] ) && ( 'automatic' !== $s['by'] || GuardNgin_Schedule::is_night() ) ) { // By itself things are deleted only at night.
			GuardNgin_Goes::look();
			// Its own line in History, with its own copy. When PHP is killed before this, the next night does it: the plugin is in the list now.
			GuardNgin_Fixes::apply( GuardNgin_Clean_List::FIX . $s['slug'], $s['by'] );
		}
		GuardNgin_Job::clock();
		foreach ( array( 'security:aios', 'updates:compare' ) as $part ) {
			isset( $all[ explode( ':', $part )[0] ] ) && GuardNgin_Runner::slice( $part );
		}
		GuardNgin_Job::clock( null );
	}
}
