<?php
/**
 * Our standard settings of the plugins that every website has. It compares them, and sets them in small steps: write, look at the
 * website, and put the old values of this step back when something is not as before.
 *
 * What only makes the website safer, and nobody notices, it sets by itself everywhere. The rest too, where GuardNgin has installed the
 * plugin or nobody has ever set it up. Where somebody else has chosen the settings, the rest is a list, and a person decides once for all
 * of it. When somebody changes a setting later, a safe one goes back by itself once. After that, and for all others, it stays as that person
 * wants it, and a notice says what was changed, and when.
 *
 * A plugin whose class says firm() is another case: there GuardNgin decides about all settings, everywhere, and sets them back each time.
 *
 * One step can take longer than one request, and PHP can be killed at any moment. So the work is a note in the database, and every
 * change is written down before it is made. A later request goes on from there: GuardNgin_Standard_Timer.
 *
 * What a plugin needs is in a class of its own, see GuardNgin_Standard_Profile.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';
require_once __DIR__ . '/class-guardngin-fix-log.php';
require_once __DIR__ . '/class-guardngin-clock.php';
require_once __DIR__ . '/class-guardngin-text.php';
require_once __DIR__ . '/class-guardngin-standard-timer.php';
require_once __DIR__ . '/class-guardngin-standard-profile.php';
require_once __DIR__ . '/class-guardngin-standard-proxy.php';
require_once __DIR__ . '/class-guardngin-standard-install.php';

/**
 * Class GuardNgin_Standard
 */
class GuardNgin_Standard {

	/** Option: id of the plugin => see state(). */
	const OPTION = 'guardngin_standard';

	/**
	 * Option: id of the plugin => name => value. Our team can set the standard with a script, before this version of GuardNgin is on a website.
	 * The script leaves this note, so that GuardNgin knows which values are no choice of somebody else.
	 */
	const HAND = 'guardngin_standard_hand';

	/** The plugins with a standard: id => class. The file of a class is class-guardngin-standard-<id>.php. */
	const PROFILES = array(
		'aios'     => 'GuardNgin_Standard_Aios',
		'firewall' => 'GuardNgin_Standard_Firewall',
		'login'    => 'GuardNgin_Standard_Login',
		'updraft'  => 'GuardNgin_Standard_Updraft',
		'rocket'   => 'GuardNgin_Standard_Rocket',
	);

	/** Start of the names of all actions of this class. */
	const FIX = 'standard-';

	/** The reason when there was no answer. It says nothing about the setting, so that one is tried again another day. */
	const SILENT = 'The website gave GuardNgin no answer.';

	/** Another one of that kind, see GuardNgin_Rocket_Fonts. */
	const FONTS = 'The files of Google Fonts did not all arrive, so the fonts still come from Google.';

	/** Seconds of work in one request. Some hosts stop PHP after 30. */
	const TIME = 18;

	/**
	 * So many times a test may give no answer, and so many times a killed step is tested again. Then the old values come back.
	 * When PHP is killed as many times after that, it ends without a test, and says so.
	 */
	const TRIES = 3;

	/** So many days a notice about a change of somebody else is shown. History keeps it. */
	const DAYS = 7;

	/** firm(): one line in History about the same setting in so many days. And when settings were changed so often in them, it is no person any more. */
	const MONTH = 30;
	const MANY  = 3;

	/** Only for tests: more plugins, id => class. @var array */
	public static $more = array();

	/** When the work of this request began. @var float */
	private static $start = 0;

	/** Seconds that one look at the website took in this request. @var float */
	private static $slow = 0;

	// ---------------------------------------------------------------- Profiles.

	/**
	 * The class for a plugin.
	 *
	 * @param string $id Id.
	 * @return string|null Null = there is none in this version.
	 */
	public static function profile( $id ) {
		$all   = self::PROFILES + self::$more;
		$class = isset( $all[ $id ] ) ? $all[ $id ] : '';
		$file  = __DIR__ . '/class-guardngin-standard-' . $id . '.php';
		if ( $class && ! class_exists( $class, false ) && is_file( $file ) ) {
			require_once $file;
		}
		return $class && class_exists( $class, false ) ? $class : null;
	}

	/**
	 * The actions with a button and a line in History, for GuardNgin_Fixes::all().
	 *
	 * @return array
	 */
	public static function fixes() {
		$out = array();
		foreach ( array_keys( self::PROFILES + self::$more ) as $id ) {
			$class = self::profile( $id );
			if ( ! $class ) {
				continue;
			}
			$name                              = $class::name();
			$undo                              = ! $class::firm() || $class::visible(); // Else the next check would set it again.
			// PHP killed before the first change: tried again after some days.
			$out[ self::FIX . $id ]           = array( 'title' => $class::title(), 'auto' => true, 'undo' => $undo, 'retry' => true );
			$out[ self::FIX . $id . '-keep' ] = array( 'title' => 'Leave ' . $name . ' as it is', 'auto' => false, 'undo' => true );
			$out[ self::FIX . $id . '-back' ] = array( 'title' => 'Set the changed settings of ' . $name . ' back to the standard', 'auto' => false, 'undo' => $undo );
			if ( 'rocket' === $id ) {
				$out[ GuardNgin_Return_Work::no( $id ) ] = array( 'title' => 'Leave WP Rocket off', 'auto' => false, 'undo' => true ); // lane back.
			}
			if ( 'login' !== $id ) { // lane back: GuardNgin_Return_Work brings the login address back.
				$out[ self::FIX . $id . '-again' ] = array( 'title' => 'Set ' . $name . ' up as it was before it was removed', 'auto' => true, 'undo' => $undo );
			}
			foreach ( $class::buttons() as $more => $b ) {
				$out[ self::FIX . $id . '-' . $more ] = array( 'title' => $b['title'], 'auto' => ! empty( $b['auto'] ), 'undo' => $undo ) + ( empty( $b['auto'] ) ? array() : array( 'retry' => true ) );
			}
		}
		return $out + GuardNgin_Standard_Install::fixes();
	}

	/**
	 * Is this one of the actions here?
	 *
	 * @param string $fix Name.
	 * @return bool
	 */
	public static function has( $fix ) {
		return 0 === strpos( $fix, self::FIX );
	}

	/**
	 * Is this an action of a plugin about which GuardNgin decides? Then an Undo or a "Leave it" from before does not hold it up.
	 *
	 * @param string $fix Name.
	 * @return bool
	 */
	public static function is_firm( $fix ) {
		$class = self::has( $fix ) ? self::profile( self::parts( $fix )[0] ) : null;
		return $class && '' === self::parts( $fix )[1] && $class::firm();
	}

	/**
	 * Plugin and button of an action.
	 *
	 * @param string $fix Name.
	 * @return array Id and button. The button is empty for all together.
	 */
	private static function parts( $fix ) {
		$parts = explode( '-', substr( $fix, strlen( self::FIX ) ), 2 );
		return array( $parts[0], isset( $parts[1] ) ? $parts[1] : '' );
	}

	// ---------------------------------------------------------------- What is known.

	/**
	 * What is known about the settings of one plugin.
	 *
	 * @param string $id Id.
	 * @return array agreed = since when GuardNgin may set more than the safe ones by itself, 0 = a person has not decided yet. first = the
	 *               values before the first change of GuardNgin. seen, look = values of the last look, and its time. moved = changes of
	 *               somebody else: name => old, new, from, to, stays. back = name => when GuardNgin has set it back by itself. kept =
	 *               values that a person wants to keep. refused = name => why, time: the website did not work with it. later = why the
	 *               last try could not work, and its time. own = values that GuardNgin has set by itself, and nobody has touched since. Also
	 *               after a click, when the setting counts only for some time: "ends" in GuardNgin_Standard_Profile::settings().
	 *               Only with firm(): changes = times at which somebody had changed something, said = name => when History said it last, heard =
	 *               when heard() has read what a person took back before that.
	 */
	public static function state( $id ) {
		$all = GuardNgin_Lock::fresh( self::OPTION, array() );
		$one = is_array( $all ) && isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : array();
		return $one + array( 'agreed' => 0, 'first' => array(), 'seen' => array(), 'look' => 0, 'moved' => array(), 'back' => array(), 'kept' => array(), 'refused' => array(), 'later' => array(), 'own' => array(), 'changes' => array(), 'said' => array(), 'heard' => 0 );
	}

	/**
	 * Keep it.
	 *
	 * @param string $id  Id.
	 * @param array  $new Parts that are new.
	 */
	private static function save( $id, $new ) {
		if ( GuardNgin_Site::readonly() ) {
			return;
		}
		$was        = self::state( $id );
		$all        = get_option( self::OPTION, array() );
		$all        = is_array( $all ) ? $all : array();
		$all[ $id ] = $new + $was;
		$all[ $id ] === $was || update_option( self::OPTION, $all, false );
	}

	/**
	 * GuardNgin has installed this plugin itself, so nobody else has chosen its settings: it may set all but the risky ones by itself.
	 *
	 * @param string $id Id.
	 */
	public static function agree( $id ) {
		self::state( $id )['agreed'] || self::save( $id, array( 'agreed' => time() ) );
	}

	/**
	 * Take the note of the script over, see HAND. Only values that are still the ones of the script.
	 *
	 * @param string $id Id. Its plugin is ready.
	 */
	private static function by_hand( $id ) {
		$all = get_option( self::HAND );
		if ( ! isset( $all[ $id ] ) || ! is_array( $all[ $id ] ) || GuardNgin_Site::readonly() ) {
			return;
		}
		$class = self::profile( $id );
		$own   = array();
		foreach ( $class::read( array_keys( $all[ $id ] ) ) as $name => $is ) {
			null !== $is && self::same( $is, $all[ $id ][ $name ] ) && $own[ $name ] = $is;
		}
		$st  = self::state( $id );
		$new = array( 'seen' => $own + $st['seen'], 'own' => $own + $st['own'] );
		foreach ( array( 'moved', 'kept', 'refused' ) as $part ) {
			$new[ $part ] = array_diff_key( $st[ $part ], $own );
		}
		self::save( $id, $new );
		delete_option( self::HAND );
	}

	/**
	 * Until 1.7.4 an Undo of these settings was only a note and a line in History, and firm() does not count that note. So what a person took
	 * back then is written down once as it is today, for the settings of that line and no others. Not when somebody set them again later.
	 *
	 * @param string $id Id. Its plugin is ready.
	 */
	private static function heard( $id ) {
		$st = self::state( $id );
		if ( $st['heard'] ) {
			return;
		}
		$class = self::profile( $id );
		$off   = get_option( GuardNgin_Fix_Log::OFF );
		$off   = isset( $off[ self::FIX . $id ]['why'] ) && 'undone' === $off[ self::FIX . $id ]['why'] ? $off[ self::FIX . $id ] : null;
		$back  = array();
		foreach ( GuardNgin_Fix_Log::log() as $l ) {
			if ( ! self::has( $l['fix'] ) || self::parts( $l['fix'] )[0] !== $id || ! $l['ok'] || ! is_array( $l['new'] ) ) {
				continue;
			}
			if ( $l['undone'] ) {
				$back = array_fill_keys( array_keys( $l['new'] ), $l['undone'] ) + $back;
				$off  = self::FIX . $id === $l['fix'] ? null : $off;
				continue;
			}
			foreach ( $back as $name => $time ) {
				if ( array_key_exists( $name, $l['new'] ) && $time < $l['time'] ) {
					unset( $back[ $name ] );
				}
			}
		}
		// History has only the newest lines. Then the values that were noted at the Undo say which settings it was.
		$back += $off ? array_fill_keys( array_keys( $st['kept'] ), $off['time'] ) : array();
		$new   = array();
		foreach ( array_intersect_key( $back, $class::settings() ) as $name => $time ) {
			$new[ $name ] = array( 'time' => $time, 'why' => 'A person took it back.', 'person' => 1 );
		}
		self::save( $id, array( 'heard' => time(), 'refused' => $new + $st['refused'] ) );
	}

	/**
	 * A value for a comparison: plugins save on and off as true, 1, "1", "" or 0.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function plain( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'plain' ), $value );
		}
		return true === $value ? '1' : ( null === $value || false === $value || '0' === (string) $value ? '' : (string) $value );
	}

	/**
	 * Are two values the same?
	 *
	 * @param mixed $a Value.
	 * @param mixed $b Value.
	 * @return bool
	 */
	public static function same( $a, $b ) {
		return self::plain( $a ) === self::plain( $b );
	}

	/**
	 * Is this value as we want it?
	 *
	 * @param array $s  Setting.
	 * @param mixed $is Value.
	 * @return bool
	 */
	private static function good( $s, $is ) {
		return isset( $s['good'] ) ? (bool) call_user_func( $s['good'], $is ) : self::same( $is, isset( $s['to'] ) ? call_user_func( $s['to'], $is ) : $s['want'] );
	}

	/**
	 * The new value.
	 *
	 * @param array $s  Setting.
	 * @param mixed $is Value of now.
	 * @return mixed
	 */
	private static function to( $s, $is ) {
		return isset( $s['to'] ) ? call_user_func( $s['to'], $is ) : $s['want'];
	}

	/**
	 * What GuardNgin sets, in a list without values: a setting that it switches off must not sound as if it goes on.
	 *
	 * @param array $s Setting.
	 * @return string
	 */
	private static function words( $s ) {
		return $s['words'] . ( ! isset( $s['say'] ) && isset( $s['want'] ) && '' === self::plain( $s['want'] ) ? ' (off)' : '' );
	}

	/**
	 * A value in words.
	 *
	 * @param array $s     Setting.
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function say( $s, $value ) {
		if ( isset( $s['say'] ) ) {
			return (string) call_user_func( $s['say'], $value );
		}
		$value = self::plain( $value );
		if ( is_array( $value ) ) {
			return $value ? GuardNgin_Tools::join( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), 5 ) : 'empty';
		}
		$on = isset( $s['want'] ) && in_array( self::plain( $s['want'] ), array( '1', '' ), true );
		if ( $on && in_array( $value, array( '1', '' ), true ) ) {
			return $value ? 'on' : 'off';
		}
		return '' === $value ? 'nothing' : '"' . GuardNgin_Text::short( $value ) . '"';
	}

	/**
	 * One setting that is not as we want it, as a line for a person.
	 *
	 * @param array $s  Setting.
	 * @param mixed $is Value of now.
	 * @return string
	 */
	private static function line( $s, $is ) {
		return ucfirst( $s['words'] ) . ': now ' . self::say( $s, $is ) . ', the standard is ' . self::say( $s, self::to( $s, $is ) ) . '. ' . $s['why'];
	}

	/**
	 * Compare the settings of a plugin with the standard, and see what somebody has changed since the last look.
	 *
	 * @param string $id Id.
	 * @return array why = it cannot be looked at. all = the settings. is = values. off = names that are not as we want them, dark = names that cannot
	 *               be read, state = see state(), firm = see GuardNgin_Standard_Profile::firm().
	 */
	public static function compare( $id ) {
		$class = self::profile( $id );
		$why   = $class ? $class::ready() : 'This version of GuardNgin has no standard for this plugin.';
		$out   = array( 'why' => $why, 'all' => array(), 'is' => array(), 'off' => array(), 'dark' => array(), 'state' => self::state( $id ), 'firm' => false );
		if ( $why ) {
			return $out;
		}
		$out['firm'] = $class::firm();
		$out['firm'] && $class::visible() && self::heard( $id );
		self::by_hand( $id );
		$out['state'] = self::state( $id );
		if ( $out['firm'] ) {
			// Nobody has to say yes, and a "Leave it" from before does not count. What the website refused is tried again some day.
			$st           = $out['state'];
			$out['state'] = array( 'agreed' => $st['agreed'] ? $st['agreed'] : time(), 'kept' => array(), 'refused' => array_filter( $st['refused'], static function ( $r ) {
				return ! empty( $r['person'] ) || $r['time'] > time() - self::MONTH * DAY_IN_SECONDS;
			} ) ) + $st;
		}
		$out['all']   = $class::settings();
		$is         = $class::read( array_keys( $out['all'] ) );
		foreach ( $out['all'] as $name => $s ) {
			if ( ! isset( $is[ $name ] ) ) {
				$out['dark'][] = $name;
				continue;
			}
			$out['is'][ $name ] = $is[ $name ];
			if ( ! self::good( $s, $is[ $name ] ) ) {
				$out['off'][] = $name;
			}
		}
		return $out;
	}

	/**
	 * What did somebody change since the last look? Not in the middle of our own work.
	 *
	 * @param string $id Id.
	 * @param array  $c  See compare().
	 * @return array The state after it.
	 */
	private static function watch( $id, $c ) {
		$was = $c['state'];
		if ( self::open() || GuardNgin_Return::open( $id ) ) { // lane back: what is different now is from the removal, not from a person.
			return $was;
		}
		$class = self::profile( $id );
		$times = (array) get_option( GuardNgin_Standard_Timer::TIMES, array() );
		$last  = $times ? max( array_map( 'intval', $times ) ) : 0;
		$sure  = $last > $was['look'];
		$new   = array( 'agreed' => $was['agreed'] ? $was['agreed'] : ( $class::fresh() ? time() : 0 ), 'seen' => $c['is'] + $was['seen'], 'look' => time(), 'moved' => $was['moved'], 'kept' => $was['kept'], 'refused' => $was['refused'], 'own' => $was['own'] );
		$say   = array();
		foreach ( $c['is'] as $name => $is ) {
			if ( ! array_key_exists( $name, $was['seen'] ) || self::same( $was['seen'][ $name ], $is ) ) {
				continue;
			}
			unset( $new['moved'][ $name ], $new['kept'][ $name ], $new['refused'][ $name ], $new['own'][ $name ] );
			if ( ! in_array( $name, $c['off'], true ) || ! empty( $c['all'][ $name ]['always'] ) ) {
				continue; // Another good value, or it has a point anyway.
			}
			// A safe one goes back by itself once. Who changes it again wants it so. One with "stays" never does.
			$stays = ! $c['firm'] && ( 'safe' !== $c['all'][ $name ]['kind'] || ! empty( $c['all'][ $name ]['stays'] ) || isset( $was['back'][ $name ] ) );
			if ( $stays ) {
				$new['kept'][ $name ] = $is;
			}
			$new['moved'][ $name ] = array( 'old' => $was['seen'][ $name ], 'new' => $is, 'from' => $was['look'], 'to' => $sure ? $last : time(), 'sure' => $sure, 'stays' => $stays );
			$say[ $name ]          = self::moved( $c['all'][ $name ], $new['moved'][ $name ] );
		}
		if ( $c['firm'] ) {
			$since          = time() - self::MONTH * DAY_IN_SECONDS;
			$later          = static function ( $time ) use ( $since ) {
				return $time > $since;
			};
			$say            = array_filter( $say, static function ( $name ) use ( $c ) {
				return 'show' !== $c['all'][ $name ]['kind']; // That one does not go back.
			}, ARRAY_FILTER_USE_KEY );
			$new['changes'] = array_values( array_filter( $was['changes'], $later ) );
			$say && $new['changes'][] = time();
			$said           = array_filter( $was['said'], $later );
			$say            = array_diff_key( $say, $said );
			$new['said']    = $said + array_fill_keys( array_keys( $say ), time() );
			$say && $say[]  = 'GuardNgin sets it back, and says it only once in ' . self::MONTH . ' days.';
		}
		foreach ( $new['moved'] as $name => $m ) {
			if ( ! isset( $c['all'][ $name ] ) || $m['to'] < time() - self::DAYS * DAY_IN_SECONDS ) {
				unset( $new['moved'][ $name ] );
			}
		}
		self::save( $id, $new );
		$say && GuardNgin_Events::add( 'plugin', self::FIX . $id . '-changed', 'info', 'Somebody changed settings of ' . $class::name() . ': ' . ( count( $say ) - ( $c['firm'] ? 1 : 0 ) ), array( 'what' => implode( ' ', $say ) ) );
		return $new + $was;
	}

	/**
	 * A change of somebody else, as a line for a person.
	 *
	 * @param array $s Setting.
	 * @param array $m See state().
	 * @return string
	 */
	private static function moved( $s, $m ) {
		return ucfirst( $s['words'] ) . ': before ' . self::say( $s, $m['old'] ) . ', then ' . self::say( $s, $m['new'] ) . ', changed ' . ( $m['sure'] ? 'on ' . self::when( $m['to'] ) : 'between ' . self::when( $m['from'] ) . ' and ' . self::when( $m['to'] ) ) . '.';
	}

	/**
	 * The settings that are not as we want them, by what happens with them.
	 *
	 * @param array $c See compare(), with the state after watch().
	 * @return array auto, ask, strict (somebody has chosen more than the standard asks for: that is no question), kept, refused, show, and one
	 *               more for each button.
	 */
	private static function sort( $c ) {
		$out = array( 'auto' => array(), 'ask' => array(), 'strict' => array(), 'kept' => array(), 'refused' => array(), 'show' => array() );
		$st  = $c['state'];
		foreach ( $c['off'] as $name ) {
			$s = $c['all'][ $name ];
			if ( 'show' === $s['kind'] ) {
				$to = 'show';
			} elseif ( empty( $s['always'] ) && array_key_exists( $name, $st['kept'] ) && self::same( $st['kept'][ $name ], $c['is'][ $name ] ) ) {
				$to = 'kept';
			} elseif ( isset( $st['refused'][ $name ] ) ) {
				$to = 'refused';
			} elseif ( 'click' === $s['kind'] ) {
				$to = isset( $s['more'] ) ? 'more-' . $s['more'] : 'ask';
			} else {
				$to = 'safe' === $s['kind'] || $st['agreed'] ? 'auto' : ( isset( $s['strict'] ) && call_user_func( $s['strict'], $c['is'][ $name ] ) ? 'strict' : 'ask' );
			}
			$out[ $to ][] = $name;
		}
		return $out;
	}

	/**
	 * Settings that somebody changed in the last days and that stay like that.
	 *
	 * @param array $c  See compare().
	 * @param array $by See sort().
	 * @return array Names.
	 */
	private static function theirs( $c, $by ) {
		return array_values( array_intersect( $by['kept'], array_keys( $c['state']['moved'] ) ) );
	}

	/**
	 * The points about one plugin, for a check.
	 *
	 * @param string $id Id.
	 * @return array Items. fact = it is only for our team, and the check makes no point of it.
	 */
	public static function points( $id ) {
		$t = 'GuardNgin_Tools';
		$c = self::compare( $id );
		if ( ! self::profile( $id ) ) {
			return array();
		}
		$class = self::profile( $id );
		$name  = $class::name();
		$fix   = self::FIX . $id;
		if ( $c['why'] ) {
			return array( $t::item( $fix, 'info', 'The settings of ' . $name . ' were not compared', $c['why'] ) + array( 'unknown' => 'try' ) );
		}
		$c['state'] = self::watch( $id, $c );
		$open       = self::open();
		$out        = array();
		if ( $open && $open['id'] === $id ) {
			$out[] = $t::item( $fix, 'info', 'GuardNgin is setting ' . $name . ' at the moment', self::progress( $open ) );
			return $out;
		}
		if ( GuardNgin_Return::open( $id ) ) {
			return array( $t::item( $fix, 'info', 'GuardNgin is setting ' . $name . ' at the moment', 'It was removed and is back. GuardNgin sets it up as it was. It goes on by itself in some minutes. You can close this page.' ) ); // lane back.
		}
		$by    = self::sort( $c );
		$lines = static function ( $names ) use ( $c ) {
			$out = array();
			foreach ( $names as $n ) {
				$out[] = self::line( $c['all'][ $n ], $c['is'][ $n ] );
			}
			return implode( ' ', $out );
		};
		// All their words. A long list is cut, or nobody reads it.
		$list  = static function ( $names, $new = false ) use ( $c ) {
			$all  = array();
			foreach ( $names as $n ) {
				$all[] = $new ? self::words( $c['all'][ $n ] ) : $c['all'][ $n ]['words'];
			}
			$more = count( $all ) - 12;
			return implode( ', ', $more > 1 ? array_slice( $all, 0, 12 ) : $all ) . ( $more > 1 ? ' and ' . $more . ' more' : '' );
		};
		$later = $c['state']['later'];
		// Nobody who only looks after the content can decide this: it is work for our team. But a question about the backup is never quiet.
		$note = array( 'who' => 'team' );
		$team = 'updraft' === $id ? array() : $note;
		$last = $later ? 'The last try did not work: ' . $later['why'] . ' ' : '';
		if ( $by['auto'] ) {
			$many  = ! $c['firm'] && isset( $later['tries'] ) && $later['tries'] >= self::TRIES;
			$own   = $class::point();
			$own   = $own ? $own : array( 'Settings of ' . $name . ' that GuardNgin sets: ' . count( $by['auto'] ), ucfirst( $list( $by['auto'], true ) ) . '. It sets them in small steps, tests the website after each one, and goes back when something is not as before.' );
			$out[] = $t::item( $fix, $many ? 'ask' : 'fix', $own[0], $last . $own[1], $fix ) + ( $many ? $team : ( $c['firm'] ? $note : array() ) );
		}
		if ( $by['ask'] ) {
			$out[] = $t::item( $fix . '-list', 'ask', 'Settings of ' . $name . ' that are not as in the standard: ' . count( $by['ask'] ), ( $by['auto'] ? '' : $last ) . 'Somebody else has set this plugin, so a person decides. The button sets them in small steps, tests the website after each one, and goes back when something is not as before. ' . $lines( $by['ask'] ), $fix ) + array( 'fixes' => array( $fix . '-keep' ) ) + $team;
		}
		if ( $c['state']['moved'] && ! $c['firm'] ) {
			$theirs = self::theirs( $c, $by );
			$say    = array();
			foreach ( $c['state']['moved'] as $n => $m ) {
				$back  = isset( $c['state']['back'][ $n ] ) && ! $m['stays'];
				$say[] = self::moved( $c['all'][ $n ], $m ) . ( $m['stays'] ? ( in_array( $n, $theirs, true ) ? ' It stays like that.' : '' ) : ( $back ? ' GuardNgin has set it back.' : ' GuardNgin sets it back by itself, once.' ) );
			}
			$out[] = $t::item( $fix . '-changed', 'info', 'Somebody changed settings of ' . $name . ': ' . count( $say ), implode( ' ', $say ) . ( $theirs ? ' The button sets the standard again.' : '' ), $theirs ? $fix . '-back' : '' ) + $note;
		}
		foreach ( $class::buttons() as $more => $b ) {
			if ( ! empty( $by[ 'more-' . $more ] ) ) {
				$auto  = ! empty( $b['auto'] );
				$item  = $t::item( $fix . '-' . $more, $auto ? 'fix' : 'ask', isset( $b['says'] ) ? $b['says'] : $b['title'], $b['why'] . ' ' . $lines( $by[ 'more-' . $more ] ), $fix . '-' . $more ) + ( $auto ? array() : array( 'confirm' => $b['why'] ) );
				$item += isset( $b['who'] ) && 'you' === $b['who'] ? array() : $team;
				$out[] = $item + ( isset( $b['now'] ) && call_user_func( $b['now'] ) ? array( 'now' => true ) : array() );
			}
		}
		if ( $by['refused'] ) {
			$say   = array();
			$taken = 0;
			foreach ( $by['refused'] as $n ) {
				$r      = $c['state']['refused'][ $n ];
				$taken += empty( $r['person'] ) ? 0 : 1;
				$say[]  = ucfirst( $c['all'][ $n ]['words'] ) . ': tried on ' . self::when( $r['time'] ) . '. ' . $r['why'];
			}
			$again = ' The old values are back.' . ( $c['firm'] ? '' : ' GuardNgin does not try it again.' );
			if ( $c['firm'] ) {
				$again .= $taken < count( $say ) ? ' GuardNgin tries it again after ' . self::MONTH . ' days.' : '';
				$again .= $taken ? ' GuardNgin does not set again what a person took back.' : '';
			}
			$out[] = $t::item( $fix . '-refused', 'info', 'This website does not work with some settings of the standard for ' . $name . ': ' . count( $by['refused'] ), implode( ' ', $say ) . $again ) + $note;
		}
		$kept = array_diff( $by['kept'], $c['state']['moved'] ? array_keys( $c['state']['moved'] ) : array() );
		if ( $by['show'] || $kept ) {
			$out[] = $t::item( $fix . '-other', 'info', 'Other settings of ' . $name . ' than usual: ' . ( count( $by['show'] ) + count( $kept ) ), trim( $lines( $by['show'] ) . ( $kept ? ' A person wants to keep these: ' . $list( $kept ) . '.' : '' ) ) ) + $note;
		}
		if ( $c['dark'] ) {
			$out[] = $t::item( $fix . '-dark', 'info', 'Settings of ' . $name . ' that could not be read: ' . count( $c['dark'] ), $list( $c['dark'] ) . '. Nobody knows how they are set. Often this version of the plugin has another name for them.' ) + array( 'unknown' => 'never' ) + $note;
		}
		if ( $c['firm'] ) {
			$n = count( $c['state']['changes'] );
			foreach ( $out as $k => $i ) {
				$out[ $k ] += $i['id'] === $fix ? array() : array( 'fact' => true );
			}
			if ( $n > self::MANY ) {
				$out[] = $t::item( $fix . '-changed', 'info', 'Somebody, or another plugin, changes the settings of ' . $name . ' again and again: ' . $n, 'So often in ' . self::MONTH . ' days. GuardNgin sets them back with each check. What changes them? History says what was changed first.' ) + array( 'fact' => true );
			}
		}
		if ( ! array_filter( $out, static function ( $i ) {
			return empty( $i['fact'] );
		} ) && $c['is'] ) {
			$out[] = $t::item( $fix, 'ok', ucfirst( $name ) . ' is set as in the standard: ' . ( count( $c['is'] ) - count( $c['off'] ) ) . ( 1 === count( $c['is'] ) - count( $c['off'] ) ? ' setting' : ' settings' ), $by['strict'] ? 'Stricter than the standard, and it stays like that: ' . $list( $by['strict'] ) . '.' : '' );
		}
		return array_merge( $out, $class::also() );
	}

	/**
	 * A time for a person.
	 *
	 * @param int $time Time.
	 * @return string
	 */
	private static function when( $time ) {
		return wp_date( 'j F Y, H:i', $time );
	}

	// ---------------------------------------------------------------- The buttons.

	/**
	 * Do one of the actions, for GuardNgin_Fixes.
	 *
	 * @param string $fix  Name.
	 * @param bool   $auto Nobody has clicked.
	 * @param string $key  Key of its line in History.
	 * @return array ok, message, old, new, half = it goes on in the next request.
	 */
	public static function run( $fix, $auto = false, $key = '' ) {
		list( $id, $more ) = self::parts( $fix );
		$no                = static function ( $why ) {
			return array( 'ok' => false, 'message' => $why, 'later' => 1 );
		};
		$open = self::open();
		if ( $open ) {
			return $no( 'GuardNgin is still working on ' . self::called( $open['id'] ) . '. Try it again in some minutes. Nothing was changed.' );
		}
		if ( 'install' === $more ) {
			return GuardNgin_Standard_Install::install( $id, $auto );
		}
		if ( 'leave' === $more ) {
			return GuardNgin_Return_Work::leave( $id ); // lane back.
		}
		$class = self::profile( $id );
		$class && ! $class::ready() && 'keep' !== $more && $class::prepare();
		$c = self::compare( $id );
		if ( $c['why'] ) {
			return $no( $c['why'] . ' Nothing was changed.' );
		}
		$c['state'] = self::watch( $id, $c );
		$by         = self::sort( $c );
		if ( 'keep' === $more ) {
			return self::keep( $id, $c, $by['ask'] );
		}
		if ( '' === $more ) {
			$names = $auto ? $by['auto'] : array_merge( $by['auto'], $by['ask'] );
		} elseif ( 'back' === $more ) {
			$names = self::theirs( $c, $by );
		} elseif ( 'again' === $more ) {
			$to    = self::before( $id, $c ); // lane back.
			$names = array_keys( $to );
		} else {
			$names = isset( $by[ 'more-' . $more ] ) ? $by[ 'more-' . $more ] : array();
		}
		if ( ! $names && $c['off'] ) {
			return $no( 'There is nothing here that this button may set. Load the page again: it says what is left, and why. Nothing was changed.' );
		}
		if ( ! $names ) {
			return array( 'ok' => true, 'message' => 'Looked at just now: ' . self::called( $id ) . ' is set like that already. Nothing was changed.' );
		}
		$steps = array();
		$new   = array();
		$old   = array();
		$own   = $by['auto'];
		foreach ( $c['all'] as $name => $s ) {
			if ( in_array( $name, $names, true ) ) {
				empty( $s['ends'] ) || $own[] = $name;
				$steps[ isset( $s['step'] ) ? $s['step'] : '.' . $name ][] = $name;
				$old[ $name ] = $c['is'][ $name ];
				$new[ $name ] = self::to( $s, $c['is'][ $name ] );
				if ( 'again' === $more ) {
					list( $old[ $name ], $new[ $name ] ) = $to[ $name ]; // lane back.
				}
			}
		}
		return self::start( array( 'id' => $id, 'fix' => $fix, 'key' => $key, 'auto' => $auto, 'todo' => array_values( $steps ), 'old' => $old, 'new' => $new, 'own' => array_values( array_intersect( $names, $own ) ) ) );
	}

	/**
	 * Lane back: what is not as at the last look, after the plugin was removed and came back. Not what is only shown or asks for a click,
	 * unless it was as in the standard.
	 *
	 * @param string $id Id.
	 * @param array  $c  See compare().
	 * @return array Name => value for the way back, and the one to set.
	 */
	private static function before( $id, $c ) {
		$class = self::profile( $id );
		$lost  = $class::torn( $c['is'] );
		$out   = array();
		foreach ( array_intersect_key( $c['all'], $c['is'], $c['state']['seen'] ) as $name => $s ) {
			$was = $c['state']['seen'][ $name ];
			if ( null === $was || 'show' === $s['kind'] || ( 'click' === $s['kind'] && ! self::good( $s, $was ) ) ) {
				continue;
			}
			if ( ! self::same( $was, $c['is'][ $name ] ) ) {
				$out[ $name ] = array( $c['is'][ $name ], $was );
			} elseif ( in_array( $name, $lost, true ) ) {
				$out[ $name ] = array( '', $was ); // It is set, and it does not work. The way back is to switch it off.
			}
		}
		return $out;
	}

	/**
	 * Lane back: is something not as it was before the plugin was removed?
	 *
	 * @param string $id Id.
	 * @return bool
	 */
	public static function differs( $id ) {
		$c = self::compare( $id );
		return ! $c['why'] && self::before( $id, $c );
	}

	/**
	 * A person wants to keep the values of now.
	 *
	 * @param string $id    Id.
	 * @param array  $c     See compare().
	 * @param array  $names Names.
	 * @return array ok, message, old, new.
	 */
	private static function keep( $id, $c, $names ) {
		if ( ! $names ) {
			return array( 'ok' => false, 'message' => 'There is nothing to decide any more. Load the page again.' );
		}
		$now = array_intersect_key( $c['is'], array_flip( $names ) );
		self::save( $id, array( 'kept' => $now + $c['state']['kept'] ) );
		return array( 'ok' => true, 'message' => 'These settings stay as they are: ' . count( $now ) . '. GuardNgin says it again when somebody changes them.', 'old' => array(), 'new' => array( 'kept' => $names ) );
	}

	/**
	 * Undo: the values from before the action. Not a setting that somebody changed again since.
	 *
	 * @param array $line Line of History.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		list( $id, $more ) = self::parts( $line['fix'] );
		$open              = self::open();
		$no                = static function ( $why ) {
			return array( 'ok' => false, 'message' => $why );
		};
		if ( $open ) {
			return $no( 'GuardNgin is still working on ' . self::called( $open['id'] ) . '. Try it again in some minutes. Nothing was put back.' );
		}
		if ( 'install' === $more ) {
			return GuardNgin_Standard_Install::undo( $id );
		}
		if ( 'leave' === $more ) {
			return GuardNgin_Return_Work::ask( $id ); // lane back.
		}
		if ( 'keep' === $more ) {
			$state = self::state( $id );
			self::save( $id, array( 'kept' => array_diff_key( $state['kept'], array_flip( $line['new']['kept'] ) ) ) );
			return array( 'ok' => true, 'message' => 'The next check asks about these settings again.' );
		}
		$class = self::profile( $id );
		$why   = $class ? $class::ready() : 'This version of GuardNgin does not know this plugin.';
		if ( $why ) {
			return $no( $why . ' Nothing was put back.' );
		}
		$is   = $class::read( array_keys( $line['old'] ) );
		$back = array();
		$new  = array();
		foreach ( $line['old'] as $name => $old ) {
			if ( isset( $is[ $name ] ) && self::same( $is[ $name ], $line['new'][ $name ] ) ) {
				$back[ $name ] = $old;
				$new[ $name ]  = $is[ $name ];
			}
		}
		if ( ! $back ) {
			return $no( 'Somebody changed these settings again after this. Nothing was put back.' );
		}
		$left = count( $line['old'] ) - count( $back );
		// One step for all of them. The person knows these values, so what counts is only that the website works.
		$r = self::start( array( 'id' => $id, 'fix' => $line['fix'], 'key' => $line['key'], 'auto' => false, 'undo' => true, 'todo' => array( array_keys( $back ) ), 'old' => $new, 'new' => $back ) );
		if ( $r['ok'] && $left ) {
			$r['message'] .= ' Somebody changed ' . $left . ' of them again since. These were not touched.';
		}
		return $r;
	}

	// ---------------------------------------------------------------- The work.

	/**
	 * The work that is not finished, asked from the database itself.
	 *
	 * @return array|null
	 */
	private static function open() {
		$open = GuardNgin_Lock::fresh( GuardNgin_Standard_Timer::OPEN );
		return is_array( $open ) && isset( $open['id'], $open['fix'], $open['todo'], $open['at'] ) ? $open : null;
	}

	/**
	 * Is GuardNgin setting this plugin at the moment?
	 *
	 * @param string $id Id. Empty = any.
	 * @return bool
	 */
	public static function busy( $id = '' ) {
		$open = self::open();
		return $open && ( '' === $id || $open['id'] === $id );
	}

	/**
	 * Which work over several requests is not finished? The change of the cache plugin is one too, see GuardNgin_Fixes::busy().
	 *
	 * @return string A sentence. Empty = none.
	 */
	public static function at_work() {
		$open = self::open();
		if ( $open ) {
			return 'GuardNgin is still working on ' . self::called( $open['id'] ) . '.';
		}
		if ( GuardNgin_Security_Swap::holds() ) { // lane security-switch
			return 'GuardNgin is changing the security plugin at the moment.';
		}
		return GuardNgin_Cache_Swap::holds() /* lane cache-only */ ? 'GuardNgin is changing the cache plugin at the moment.' : '';
	}

	/**
	 * join 160: which work of GuardNgin that tests the website is not finished? Two at a time would take the change of the other for their own
	 * fault.
	 *
	 * @return string A sentence. Empty = none.
	 */
	public static function others_work() {
		$work = self::at_work();
		if ( '' !== $work ) {
			return $work;
		}
		if ( GuardNgin_Security_Swap::is_open() || GuardNgin_Cache_Swap::is_open() ) {
			return 'GuardNgin is still bringing a plugin back.'; // holds() is false while the files come, and the change goes on right after it.
		}
		if ( GuardNgin_Clean::is_on() ) {
			return 'GuardNgin is still cleaning up after a removed plugin.';
		}
		if ( GuardNgin_Way_Home::is_updating() ) {
			return 'GuardNgin is still at work on an update.';
		}
		return class_exists( 'GuardNgin_Redirects', false ) && GuardNgin_Redirects::load() && 'now' === GuardNgin_Redirect_Move::moves() ? 'GuardNgin is still testing the redirects of Redirection.' : '';
	}

	/**
	 * join 1.7.0: at_work(), and also an Undo that waits for the files of a plugin. GuardNgin_Clean has to work then, so at_work() is silent,
	 * but the note of the change is open, and it goes on right after that.
	 *
	 * @return string A sentence. Empty = none.
	 */
	public static function half_done() {
		$work = self::at_work();
		return '' === $work && ( GuardNgin_Security_Swap::is_open() || GuardNgin_Cache_Swap::is_open() ) ? 'GuardNgin is still bringing a plugin back.' : $work;
	}

	/**
	 * join 1.7.0: since when is the work of half_done() going on?
	 *
	 * @return int 0 = there is none, or nobody knows it.
	 */
	public static function since() {
		$open = self::open();
		if ( $open ) {
			return isset( $open['time'] ) ? (int) $open['time'] : 0;
		}
		$s = GuardNgin_Security_Swap::is_open() ? GuardNgin_Security_Swap::state() : ( GuardNgin_Cache_Swap::is_open() ? GuardNgin_Cache_Swap::state() : array() );
		return isset( $s['time'] ) ? (int) $s['time'] : 0;
	}

	/**
	 * join 1.7.0: one night belongs to one big change. When a page is not as before in the morning, somebody must know which of them it was. A
	 * version that closes a known hole does not wait for this, and a person who clicks does not either.
	 *
	 * @param bool $updates Also the normal updates that GuardNgin made by itself.
	 * @return string What GuardNgin did in the last 12 hours, as the begin of a sentence. Empty = nothing big.
	 */
	public static function tonight( $updates = false ) {
		$from = time() - 12 * HOUR_IN_SECONDS;
		foreach ( array( 'security' => GuardNgin_Security_Swap::state(), 'cache' => GuardNgin_Cache_Swap::state() ) as $what => $s ) {
			$s += array( 'time' => 0, 'end' => 0, 'stage' => '' );
			if ( '' !== $s['stage'] && empty( $s['refused'] ) && ( ! $s['end'] || max( $s['time'], $s['end'] ) > $from ) ) {
				return 'GuardNgin changed the ' . $what . ' plugin';
			}
		}
		foreach ( GuardNgin_Fix_Log::log() as $l ) {
			if ( GuardNgin_Security_Swap::FIRST === $l['fix'] && $l['ok'] && $l['time'] > $from ) {
				return 'GuardNgin installed All-In-One Security';
			}
		}
		$log = $updates ? get_option( 'guardngin_update_log' ) : array(); // GuardNgin_Window::LOG. That class is not always there.
		foreach ( is_array( $log ) ? $log : array() as $l ) {
			if ( 'night' === $l['by'] && empty( $l['hole'] ) && 'failed' !== $l['result'] && $l['end'] > $from ) {
				return 'GuardNgin installed updates';
			}
		}
		return '';
	}

	/**
	 * lane security-switch: GuardNgin itself has put a setting back, outside of run() and undo(). Else the next look would say that somebody
	 * changed it.
	 *
	 * @param string $id  Id.
	 * @param array  $now Name => value.
	 */
	public static function saw( $id, $now ) {
		self::save( $id, array( 'seen' => $now + self::state( $id )['seen'], 'look' => time() ) );
	}

	/**
	 * Is GuardNgin at the work of this action, or at its Undo?
	 *
	 * @param string $fix Fix.
	 * @return bool
	 */
	public static function busy_with( $fix ) {
		$open = get_option( GuardNgin_Standard_Timer::OPEN );
		return is_array( $open ) && isset( $open['fix'] ) && $open['fix'] === $fix;
	}

	/**
	 * Write it down. Without that nothing may be changed.
	 *
	 * @param array $open Work.
	 * @return bool
	 */
	private static function note( &$open ) {
		$open['at'] = time();
		update_option( GuardNgin_Standard_Timer::OPEN, $open, true );
		return self::open() === $open;
	}

	/**
	 * Name of the plugin of a work.
	 *
	 * @param string $id Id.
	 * @return string
	 */
	private static function called( $id ) {
		$class = self::profile( $id );
		return $class ? $class::name() : $id;
	}

	/**
	 * How far it is, in words.
	 *
	 * @param array $open Work.
	 * @return string
	 */
	private static function progress( $open ) {
		$all = $open['steps'];
		return ( 1 < $all ? ( $all - count( $open['todo'] ) - ( $open['now'] ? 1 : 0 ) ) . ' of ' . $all . ' steps are done. ' : '' ) . ( $open['now'] && $open['now']['until'] > self::now() + 90 ? 'The server needs up to ' . (int) ceil( ( $open['now']['until'] - self::now() ) / MINUTE_IN_SECONDS ) . ' minutes until a change counts. ' : '' ) . 'It goes on by itself in some minutes. You can close this page.';
	}

	/**
	 * Begin a work: look at the website as it is before the first change.
	 *
	 * @param array $open id, fix, key, auto, todo, old, new, undo, own (names that GuardNgin sets without being asked).
	 * @return array See run().
	 */
	private static function start( $open ) {
		self::$start = self::now();
		$class       = self::profile( $open['id'] );
		$was         = self::website( $class::pages() );
		if ( ! $was ) {
			return self::later( $open, 'GuardNgin could not test the website before the change, so nothing was changed.' );
		}
		$state = self::state( $open['id'] );
		self::save( $open['id'], array( 'first' => $state['first'] + $open['old'] ) );
		// Of a look that is planned. After a kill it would hold this work up.
		wp_clear_scheduled_hook( GuardNgin_Standard_Timer::OPEN );
		$open += array( 'undo' => false, 'steps' => count( $open['todo'] ), 'was' => $was, 'now' => null, 'done' => array(), 'bad' => array(), 'time' => time(), 'slices' => 0 );
		if ( ! self::note( $open ) ) {
			return self::later( $open, 'The database did not keep a note of GuardNgin, so nothing was changed.' );
		}
		return self::work( $open );
	}

	/**
	 * The timer goes on with a work.
	 */
	public static function go_on() {
		$open = self::open();
		if ( ! $open ) {
			$note = GuardNgin_Lock::fresh( GuardNgin_Standard_Timer::OPEN );
			// First forgotten: when PHP dies in this, the next round looks.
			delete_option( GuardNgin_Standard_Timer::OPEN );
			if ( isset( $note['look'] ) && ! self::at_once( $note['look'] ) ) {
				self::look( $note['look'] );
			}
			return;
		}
		self::$start = self::now();
		$r           = GuardNgin_Events::own(
			static function () use ( $open ) {
				return self::work( $open );
			},
			'fix ' . $open['fix']
		);
		if ( empty( $r['half'] ) ) {
			GuardNgin_Fixes::end_work( $open['key'], $r, $open['undo'] );
			// The kept points are from before the work. A request of its own, this one can be at its end.
			GuardNgin_Standard_Timer::soon( $open['id'] );
		}
	}

	/**
	 * What cannot wait for the night: an action of buttons() that GuardNgin does by itself. The caller has the lock.
	 *
	 * @param string $id Id.
	 * @return bool Something was done, or it goes on. Then the points are looked at in a request of its own.
	 */
	private static function at_once( $id ) {
		$class = self::profile( $id );
		foreach ( $class && ! $class::ready() ? $class::buttons() : array() as $more => $b ) {
			$fix = self::FIX . $id . '-' . $more;
			$in  = self::hurry( $fix );
			$c   = empty( $b['auto'] ) || ( GuardNgin_Fix_Log::off( $fix ) && ! $in ) ? array() : self::compare( $id );
			if ( ! $c ) {
				continue;
			}
			$c['state'] = self::watch( $id, $c );
			if ( empty( self::sort( $c )[ 'more-' . $more ] ) ) {
				continue;
			}
			if ( $in > 1 ) {
				GuardNgin_Standard_Timer::soon( $id, $in );
				continue;
			}
			$r = GuardNgin_Fixes::apply( $fix, 'automatic' );
			if ( $r['ok'] || ! empty( $r['half'] ) ) {
				GuardNgin_Standard_Timer::soon( $id );
				return true;
			}
			$in = self::hurry( $fix );
			$in && GuardNgin_Standard_Timer::soon( $id, $in );
		}
		return false;
	}

	/**
	 * join 160: what does not fit the website any more could not be switched off. Until it is off a real comment can go to Spam or be
	 * refused, so it is tried again within the hour and not in some days. After six tries in a day the nights go on with it.
	 *
	 * @param string $fix Fix.
	 * @return int Seconds until the next try, 1 = now. 0 = it did not fail, a person took it back, or it was tried often enough.
	 */
	private static function hurry( $fix ) {
		$off = '-ended' === substr( $fix, -6 ) ? GuardNgin_Fix_Log::off( $fix ) : null;
		if ( ! $off || 'failed' !== $off['why'] ) {
			return 0;
		}
		$n = 0;
		foreach ( GuardNgin_Fix_Log::log() as $l ) {
			$n += $l['fix'] === $fix && ! $l['ok'] && $l['time'] > time() - DAY_IN_SECONDS ? 1 : 0;
		}
		return $n < 6 ? max( 1, $off['time'] + 45 * MINUTE_IN_SECONDS - time() ) : 0;
	}

	/**
	 * Check the part with the points of a plugin again: the page says what is there now, and the next round finds what comes next.
	 *
	 * @param string $id Id.
	 */
	private static function look( $id ) {
		$class = self::profile( $id );
		$part  = $class ? $class::part() : '';
		$all   = GuardNgin_Lock::fresh( GuardNgin_Results::RESULTS );
		if ( '' === $part || GuardNgin_Site::readonly() || ! isset( $all[ explode( ':', $part )[0] ] ) ) {
			return;
		}
		GuardNgin_Job::clock();
		GuardNgin_Runner::slice( $part );
		GuardNgin_Job::clock( null );
	}

	/**
	 * GuardNgin is switched off in the middle of a work: nobody tests the last step any more, so its old values come back.
	 * The caller has the lock.
	 */
	public static function leave() {
		$open = self::open();
		if ( ! $open ) {
			return;
		}
		$class = self::profile( $open['id'] );
		$why   = 'GuardNgin was switched off before the end.';
		if ( $open['now'] && $class && ! $class::ready() ) {
			$bad = self::write( $class, $open, array_intersect_key( $open['old'], array_flip( $open['now']['names'] ) ) );
			if ( ! $bad ) {
				$open['now'] = null;
			}
		}
		$open['auto'] = true;
		GuardNgin_Fixes::end_work( $open['key'], self::finish( $open, $why ), $open['undo'] );
	}

	/**
	 * Work until it is finished, or until the time of this request is over.
	 *
	 * @param array $open Work.
	 * @return array See run().
	 */
	private static function work( $open ) {
		self::$start    = self::$start ? self::$start : self::now();
		$class          = self::profile( $open['id'] );
		$open['slices'] = $open['slices'] + 1;
		$why            = $class ? $class::ready() : 'Its class is gone.';
		if ( $why ) {
			// Switched off or updated in the middle: the values cannot be read any more.
			return self::finish( $open, $why );
		}
		while ( $open['todo'] || $open['now'] ) {
			if ( ! $open['now'] ) {
				if ( $open['slices'] > 1 || self::$slow ) {
					// Another step only when it can come to its end.
					if ( self::left() < 2 * self::$slow + 2 ) {
						return self::wait( $open, GuardNgin_Clock::BREATH );
					}
				}
				$names       = array_shift( $open['todo'] );
				$open['now'] = array( 'names' => $names, 'set' => 0, 'until' => 0, 'tries' => 0, 'back' => '', 'none' => 0, 'wrong' => 0, 'work' => 0 );
				if ( ! self::note( $open ) ) {
					$open['now'] = null;
					return self::finish( $open, 'The database did not keep a note of GuardNgin.' );
				}
			}
			$r = self::step( $class, $open );
			if ( 'wait' === $r ) {
				// Not one long pause: the server can follow earlier, and then the website may need the old values.
				return self::wait( $open, max( 5, min( MINUTE_IN_SECONDS, $open['now']['until'] - (int) self::now() ) ) );
			}
			if ( 'stop' === $r ) {
				return self::finish( $open, $open['now']['back'] );
			}
			$open['now'] = null;
			self::note( $open );
		}
		return self::finish( $open );
	}

	/**
	 * Not finished in this request.
	 *
	 * @param array $open Work.
	 * @param int   $in   Go on in so many seconds.
	 * @return array See run().
	 */
	private static function wait( $open, $in ) {
		self::note( $open );
		wp_clear_scheduled_hook( GuardNgin_Standard_Timer::OPEN );
		wp_schedule_single_event( time() + (int) $in, GuardNgin_Standard_Timer::OPEN );
		return array( 'ok' => false, 'half' => true, 'message' => self::progress( $open ) );
	}

	/**
	 * One step: write, look at the website, keep it or put the old values back.
	 *
	 * @param string $class Profile.
	 * @param array  $open  Work.
	 * @return string done, wait (go on in the next request), stop (nothing more may be changed).
	 */
	private static function step( $class, &$open ) {
		$open += array( 'theirs' => array() );
		$now   = $open['now'];
		$names = $now['names'];
		$new   = array_intersect_key( $open['new'], array_flip( $names ) );
		$old   = array_intersect_key( $open['old'], array_flip( $names ) );
		$again = 0;
		if ( $now['work'] ) {
			// PHP was killed in this step before.
			$again = ++$open['now']['tries'];
			if ( $again >= self::TRIES && ! $now['back'] ) {
				// Nothing was written while it was still getting ready.
				$open['now'] = array( 'back' => empty( $now['early'] ) ? 'The test broke off every time.' : self::FONTS, 'set' => 0 ) + $open['now'];
			}
		}
		$open['now']['work'] = 1;
		self::note( $open );
		if ( ! $open['now']['back'] ) {
			$why = '';
			if ( ! $open['now']['set'] ) {
				$why = (string) self::ask( array( $class, 'before' ), $names, $new );
				if ( 'wait' === $why ) {
					// Nothing is changed yet: it is still getting ready, and it has come a part further.
					$open['now'] = array( 'work' => 0, 'tries' => 0, 'early' => 1 ) + $open['now'];
					return 'wait';
				}
				if ( self::FONTS === $why && ! $open['now']['tries'] ) {
					// Nothing was written, so nothing has to go back.
					$open['bad'] = array_fill_keys( $names, $why ) + $open['bad'];
					return 'done';
				}
				$why = $why ? $why : self::write( $class, $open, $new );
			}
			$new = array_diff_key( $new, array_flip( $open['theirs'] ) );
			$why = $why || ! $new ? $why : self::test( $class, $open, $new );
			if ( 'wait' === $why ) {
				$open['now']['work'] = 0;
				return 'wait';
			}
			if ( '' === $why ) {
				$open['done'] = array_merge( $open['done'], array_keys( self::ours( $class, $open, $new ) ) );
				return 'done';
			}
			$open['now'] = array( 'back' => $why, 'set' => 0, 'until' => 0, 'none' => 0, 'wrong' => 0 ) + $open['now'];
			self::note( $open );
		}
		$why = $open['now']['back'];
		$bad = $open['now']['set'] ? '' : self::write( $class, $open, $old );
		if ( ! $bad ) {
			$bad = $again >= 2 * self::TRIES ? 'The test broke off every time.' : self::test( $class, $open, array_diff_key( $old, array_flip( $open['theirs'] ) ) );
		}
		if ( 'wait' === $bad ) {
			$open['now']['work'] = 0;
			return 'wait';
		}
		foreach ( array_diff( $names, $open['theirs'] ) as $name ) {
			$open['bad'][ $name ] = $why;
		}
		if ( $bad ) {
			// No answer is not the same as broken. Both times nothing more is changed.
			$open['now']['back'] = self::SILENT === $bad ? $why . ' GuardNgin put the old values back but could not test them.' : $why . ' GuardNgin put the old values back, and the website is still not as before: ' . lcfirst( $bad );
			$open['lost']        = self::SILENT === $bad ? 1 : 2;
			return 'stop';
		}
		return 'done';
	}

	/**
	 * Call a function of the profile. An error of the plugin is an answer too: the old values must come back then.
	 *
	 * @param callable $do      Function.
	 * @param mixed    ...$args What it gets.
	 * @return mixed What it gives, or a sentence with the error.
	 */
	private static function ask( $do, ...$args ) {
		try {
			return $do( ...$args );
		} catch ( Throwable $e ) {
			return 'It stopped with an error: ' . rtrim( GuardNgin_Text::short( $e->getMessage() ), '.' ) . '.';
		}
	}

	/**
	 * A person has saved one of these while GuardNgin was at it: that one stays, and from here on it does not belong to this work any more.
	 *
	 * @param string $class  Profile.
	 * @param array  $open   Work. theirs = names of such settings.
	 * @param array  $values Name => value.
	 * @return array The others.
	 */
	private static function ours( $class, &$open, $values ) {
		$is             = self::ask( array( $class, 'read' ), array_keys( $values ) );
		$open['theirs'] = array_values( array_unique( array_merge( $open['theirs'], is_array( $is ) ? $class::theirs( $is, $open ) : array() ) ) );
		return array_diff_key( $values, array_flip( $open['theirs'] ) );
	}

	/**
	 * Write values and read them again.
	 *
	 * @param string $class  Profile.
	 * @param array  $open   Work.
	 * @param array  $values Values.
	 * @return string Empty = they are saved, else what went wrong.
	 */
	private static function write( $class, &$open, $values ) {
		$values = self::ours( $class, $open, $values ); // Since the work began, or since PHP was killed.
		$why    = $values ? (string) self::ask( array( $class, 'write' ), $values ) : '';
		$values = self::ours( $class, $open, $values );
		if ( ! $values ) {
			return $why;
		}
		$is = self::ask( array( $class, 'read' ), array_keys( $values ) );
		if ( ! is_array( $is ) ) {
			return $why ? $why : (string) $is;
		}
		foreach ( $values as $name => $value ) {
			if ( ! array_key_exists( $name, $is ) || ! self::same( $is[ $name ], $value ) ) {
				return $why ? $why : 'The plugin did not keep the new value.';
			}
		}
		$why = (string) self::ask( array( $class, 'after' ), array_keys( $values ) );
		if ( $why ) {
			return $why;
		}
		$open['now']['set']   = time();
		$open['now']['until'] = (int) self::now() + (int) $class::wait( array_keys( $values ) );
		self::note( $open );
		return '';
	}

	/**
	 * Is the website as before?
	 *
	 * @param string $class  Profile.
	 * @param array  $open   Work.
	 * @param array  $values Values that must work now.
	 * @return string Empty = yes, wait = not known yet, else what is wrong.
	 */
	private static function test( $class, &$open, $values ) {
		while ( true ) {
			$is = self::website( array(), $open['was'] );
			$is = true === $is ? self::ask( array( $class, 'test' ), array_keys( $values ), $values ) : $is;
			$on = self::now() >= $open['now']['until'];
			if ( true === $is && $on ) {
				return '';
			}
			if ( $open['now']['back'] && ! $on && true !== $is && null !== $is ) {
				$is = 'wait'; // The server can still use what was just taken back.
			}
			if ( false === $is || ( is_string( $is ) && 'wait' !== $is ) ) {
				// Once can be a page in the middle of a change.
				if ( ++$open['now']['wrong'] > 1 ) {
					return is_string( $is ) ? $is : 'The website was not as before.';
				}
			} else {
				$open['now']['wrong'] = 0;
			}
			if ( null === $is && ++$open['now']['none'] >= self::TRIES ) {
				return self::SILENT;
			}
			if ( 'wait' === $is && self::now() > $open['now']['until'] + 2 * MINUTE_IN_SECONDS ) {
				return 'The website did not follow the change.';
			}
			if ( self::left() < self::$slow + 3 || ( in_array( $is, array( true, 'wait' ), true ) && $open['now']['until'] - self::now() > self::TIME ) ) {
				return 'wait';
			}
			self::pause( $on ? 2 : min( max( 1, self::left() - self::$slow - 2 ), max( 1, $open['now']['until'] - self::now() ), 6 ) );
		}
	}

	/**
	 * The end: what was set, and what was not.
	 *
	 * @param array  $open Work.
	 * @param string $why  Why it stopped before its end. Empty = it did not.
	 * @return array See run().
	 */
	private static function finish( $open, $why = '' ) {
		$id    = $open['id'];
		$name  = self::called( $id );
		$class = self::profile( $id );
		$done  = array_flip( $open['done'] );
		$old   = array_intersect_key( $open['old'], $done );
		$new   = array_intersect_key( $open['new'], $done );
		$state = self::state( $id );
		$keep  = array( 'seen' => $new + $state['seen'], 'look' => time(), 'kept' => array_diff_key( $state['kept'], $done ), 'later' => array(), 'own' => array_diff_key( $state['own'], $done ) );
		$again = 'again' === self::parts( $open['fix'] )[1];
		if ( $open['undo'] ) {
			// Values that a person has put back are the ones that this person wants.
			$keep['kept'] = $new + $keep['kept'];
			if ( $class && $class::firm() ) {
				$keep['refused'] = array_fill_keys( array_keys( $new ), array( 'time' => time(), 'why' => 'A person took it back.', 'person' => 1 ) ) + $state['refused'];
			}
		} elseif ( $again ) {
			// Lane back: nobody has decided anything new. What did not come back is no change of a person either.
			$keep = array( 'seen' => $new + array_intersect_key( $open['old'], $open['bad'] ) + $state['seen'], 'kept' => $state['kept'], 'own' => $state['own'] ) + $keep;
		} else {
			$no = array( 'time' => time(), 'why' => '' );
			foreach ( $open['bad'] as $n => $say ) {
				// No answer says nothing about the setting.
				if ( empty( $open['lost'] ) && ! in_array( $say, array( self::SILENT, self::FONTS ), true ) ) {
					$state['refused'][ $n ] = array( 'why' => $say ) + $no;
				}
			}
			$keep['own']    += array_intersect_key( $new, array_flip( isset( $open['own'] ) ? $open['own'] : array() ) );
			$keep['refused'] = array_diff_key( $state['refused'], $done );
			$keep['back']    = $state['back'];
			foreach ( array_intersect_key( $state['moved'], $done ) as $n => $m ) {
				if ( $open['auto'] ) {
					$keep['back'][ $n ] = time();
				} else {
					// A person has read it.
					unset( $state['moved'][ $n ] );
				}
			}
			$keep['moved'] = $state['moved'];
			$keep['agreed']  = $state['agreed'] ? $state['agreed'] : ( $open['auto'] || self::FIX . $id !== $open['fix'] ? 0 : time() );
		}
		self::save( $id, $keep );
		delete_option( GuardNgin_Standard_Timer::OPEN );
		wp_clear_scheduled_hook( GuardNgin_Standard_Timer::OPEN );
		self::$start = 0;
		$n           = count( $open['done'] );
		$stay        = '';
		if ( $class && ! empty( $open['theirs'] ) ) {
			$words = array_intersect_key( $class::settings(), array_flip( $open['theirs'] ) );
			$stay  = ' Somebody has changed this in ' . $name . ' at the same time, and ' . ( $class::firm() ? 'the next check sets it again: ' : 'it stays like that: ' ) . implode( ', ', array_map( array( __CLASS__, 'words' ), $words ) ) . '.';
			if ( ! $n && ! $open['bad'] && ! $why && ! $open['undo'] ) {
				return array( 'ok' => true, 'message' => 'GuardNgin has changed nothing in ' . $name . '.' . $stay );
			}
		}
		if ( $open['undo'] ) {
			return $n ? array( 'ok' => true, 'message' => 'The old settings of ' . $name . ' are back: ' . $n . '. GuardNgin does not change them again by itself.' . $stay ) : array( 'ok' => false, 'message' => trim( 'The old settings did not come back. ' . ( $why ? $why : implode( ' ', array_unique( $open['bad'] ) ) ) ) . $stay );
		}
		$b   = $class ? $class::buttons() : array();
		$b   = ! $stay && isset( $b[ self::parts( $open['fix'] )[1] ]['done'] ) ? $b[ self::parts( $open['fix'] )[1] ]['done'] : '';
		$b   = $again && $n ? 'Settings of ' . $name . ' that are as they were before it was removed: ' . $n . '. The website works as before.' : $b;
		$say = $n && $b ? $b : ( $n ? ucfirst( $name ) . ': ' . $n . ( 1 === $n ? ' setting is' : ' settings are' ) . ' as in the standard now, and the website works as before.' : 'Nothing was changed in ' . $name . '.' );
		$say .= $stay;
		if ( $open['bad'] ) {
			$words = $class ? $class::settings() : array();
			$list  = array();
			foreach ( $open['bad'] as $b => $x ) {
				$list[] = isset( $words[ $b ] ) ? self::words( $words[ $b ] ) : $b;
			}
			// After a stop the reason of the last one stands in $why.
			$say .= ' Not set: ' . implode( ', ', $list ) . '. ' . ( empty( $open['lost'] ) ? implode( ' ', array_unique( $open['bad'] ) ) . ' The old values are back.' : '' );
			$say  = rtrim( $say );
		}
		if ( $open['now'] && empty( $open['lost'] ) ) {
			$say .= ' One step was not tested to its end. Look at the settings of ' . $name . ' once.';
		}
		if ( $why ) {
			$say .= ' ' . $why . ( empty( $open['lost'] ) || 1 === $open['lost'] ? '' : ' Look at the website now.' );
		}
		if ( ! $n || ! empty( $open['lost'] ) ) {
			$tries = isset( $state['later']['tries'] ) ? $state['later']['tries'] : 0;
			$r     = self::later( $open, $say, ! empty( $open['lost'] ) && 1 < $open['lost'] ? self::TRIES : $tries );
			if ( ! $n ) {
				return $r;
			}
		}
		// Only put back what somebody had changed: History has said it, see watch().
		$none = $class && $class::firm() && $open['auto'] && ! $open['bad'] && ! $why && ! $stay && isset( $keep['back'] ) && ! array_diff_key( $new, $keep['back'] ) && ! array_diff_key( $new, $state['moved'] );
		// What was set before a stop stays, and it has its Undo.
		return array( 'ok' => true, 'message' => $say, 'old' => $old, 'new' => $new ) + ( $none ? array( 'none' => true ) : array() );
	}

	/**
	 * It did not work this time. The next night tries it again, and after some nights a person reads it.
	 *
	 * @param array    $open  Work.
	 * @param string   $why   Reason.
	 * @param int|null $tries Tries before this one. Null = as noted.
	 * @return array ok, message, later.
	 */
	private static function later( $open, $why, $tries = null ) {
		$state = self::state( $open['id'] );
		$tries = null === $tries ? ( isset( $state['later']['tries'] ) ? $state['later']['tries'] : 0 ) : $tries;
		empty( $open['undo'] ) && self::save( $open['id'], array( 'later' => array( 'why' => $why, 'time' => time(), 'tries' => $tries + 1 ) ) );
		self::$start = 0;
		return array( 'ok' => false, 'message' => $why, 'later' => 1 );
	}

	// ---------------------------------------------------------------- The website.

	/**
	 * The time. The tests have their own clock.
	 *
	 * @return float
	 */
	private static function now() {
		return GuardNgin_Rules::$clock ? call_user_func( GuardNgin_Rules::$clock[0] ) : microtime( true );
	}

	/**
	 * Wait.
	 *
	 * @param float $seconds Seconds.
	 */
	private static function pause( $seconds ) {
		GuardNgin_Rules::$clock ? call_user_func( GuardNgin_Rules::$clock[1], $seconds ) : usleep( (int) ( 1000000 * $seconds ) );
	}

	/**
	 * Seconds that this request may still work.
	 *
	 * @return float
	 */
	private static function left() {
		return self::TIME - ( self::now() - self::$start );
	}

	/**
	 * What visitors see: the home page, another page, the login page, and the pages of the profile.
	 *
	 * @param array      $pages More pages, only for the look before.
	 * @param array|null $was   How it was before. Null = nothing to compare with yet.
	 * @return array|bool|null Before: address => what it answered, null when it cannot be tested. After: true = as before, false = not, null = no answer.
	 */
	public static function website( $pages, $was = null ) {
		$from = self::now();
		$urls = $was ? array_keys( $was ) : array( home_url( '/' ) );
		if ( ! $was ) {
			foreach ( GuardNgin_Tools::sample_pages() as $name => $url ) {
				// join 160: a slow website does not answer more pages than the most important ones in one request.
				if ( 'home' !== $name && ! GuardNgin_Pace::is_slow() && untrailingslashit( home_url( '/' ) ) !== untrailingslashit( $url ) ) {
					$urls[] = $url;
					break;
				}
			}
			$urls = array_values( array_unique( array_merge( $urls, array( wp_login_url() ), $pages ) ) );
		}
		$out = array();
		$is  = true;
		foreach ( $urls as $n => $url ) {
			$r    = GuardNgin_Tools::get( add_query_arg( 'guardngin', (string) wp_rand( 1000, 99999999 ), $url ), array( 'own_time' => true /* join 160: without an answer the old values come back. The website rests after it. */, 'timeout' => GuardNgin_Pace::is_slow() ? GuardNgin_Pace::need() : 8, 'redirection' => 2 ) );
			$page = array( 'code' => $r['code'], 'title' => preg_match( '~<title[^>]*>(.*?)</title>~is', $r['body'], $m ) ? md5( trim( $m[1] ) ) : '', 'end' => false !== stripos( $r['body'], '</html>' ), 'forms' => min( 1, substr_count( strtolower( $r['body'] ), '<form' ) ) );
			if ( ! $page['code'] || ( ! $was && ! $n && 200 !== $page['code'] ) ) {
				$is = null;
				break;
			}
			if ( $was && $page !== $was[ $url ] ) {
				$is = false;
				break;
			}
			$out[ $url ] = $page;
		}
		self::$slow = max( self::$slow, self::now() - $from );
		return $was || ! $is ? $is : $out;
	}
}
