<?php
/**
 * What the dashboard says about updates, and its buttons. An item can have a list of buttons under the key "update":
 * item (what is done), text, confirm (the question before it).
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-clock.php';

/**
 * Class GuardNgin_Update_Points
 */
class GuardNgin_Update_Points {

	/** Buttons on one point. */
	const BUTTONS = 12;

	/** The updates of this website, read once in a request. @var array|null */
	private static $rows = null;

	/**
	 * Updates of one kind.
	 *
	 * @param string $kind plugin or theme.
	 * @return array Rows of GuardNgin_Update_Plan::all().
	 */
	private static function rows( $kind ) {
		self::$rows = null === self::$rows ? GuardNgin_Update_Plan::all() : self::$rows;
		return array_values( wp_list_filter( self::$rows, array( 'kind' => $kind ) ) );
	}

	/** Read everything again. */
	public static function forget() {
		self::$rows = null;
	}

	/**
	 * One row as text.
	 *
	 * @param array $x Row.
	 * @return string
	 */
	private static function line( $x ) {
		return $x['title'] . ' ' . $x['from'] . ' > ' . $x['to'];
	}

	/**
	 * What waits for its night, in groups with the same reason.
	 *
	 * @param array $rows Rows.
	 * @return string
	 */
	private static function plan( $rows ) {
		$by = array();
		foreach ( $rows as $x ) {
			$day        = 'wait' === $x['how'] && GuardNgin_Update_Plan::YOUNG === $x['why'] || $x['start'] > time() + 2 * DAY_IN_SECONDS ? wp_date( 'Y-m-d', $x['start'] ) : '';
			$why        = 'auto' === $x['how'] ? 'In the next night' : ( GuardNgin_Update_Plan::YOUNG === $x['why'] ? 'After ' . GuardNgin_Update_Plan::AGE . ' days' : 'Later, because ' . $x['why'] ); // join 1.7.0: short. GuardNgin_Facts::LABELS has the first two.
			$by[ $why ][] = self::line( $x ) . ( $day ? ' (from ' . $day . ')' : '' ) . ( $x['hole'] ? ' (closes a known hole)' : '' );
		}
		$say = array();
		foreach ( $by as $why => $names ) {
			$say[] = $why . ': ' . GuardNgin_Tools::join( $names, 12 ) . '.';
		}
		$others = array_filter( array_column( $rows, 'others', 'title' ) );
		foreach ( $others as $title => $names ) {
			$say[] = 'With ' . $title . ', ' . GuardNgin_Update_Same::others( $names ) . '.';
		}
		$others && $say[] = 'The old folder is kept for ' . GuardNgin_Update::DAYS . ' days.';
		return implode( ' ', $say );
	}

	/**
	 * What an update deletes, or can delete, in the files of the plugin or theme.
	 *
	 * @param array $x Row.
	 * @return string End of a sentence. Empty = nothing is known.
	 */
	public static function lost( $x ) {
		if ( isset( GuardNgin_Update_Same::WHY[ $x['source'] ] ) ) {
			return GuardNgin_Update_Same::full( $x['source'], $x['what'], empty( $x['others'] ) ? '' : $x['others'] ); // join 1.7.0: with the other files.
		}
		if ( 'maker' === $x['source'] ) { // lane 157.
			return 'it comes from the server of its maker, so GuardNgin cannot compare its files with an original. An update would delete changes that somebody made in them, and other files in its folder';
		}
		if ( 'other' === $x['source'] ) {
			return 'it does not come from wordpress.org, so GuardNgin cannot see whether somebody changed its files. An update would delete such changes, and other files in its folder';
		}
		return GuardNgin_Update_Same::others( empty( $x['others'] ) ? '' : $x['others'] ); // join 1.7.0.
	}

	/**
	 * A day, as the dashboard writes it. // lane 157
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	public static function day( $time ) {
		return wp_date( abs( time() - $time ) < 300 * DAY_IN_SECONDS ? 'j F' : 'j F Y', $time );
	}

	/**
	 * A night in words. // lane 157
	 *
	 * @param int $time Time in that night.
	 * @return string
	 */
	public static function night( $time ) {
		return $time <= ( GuardNgin_Clock::is_quiet() ? time() : GuardNgin_Clock::next() ) ? 'tonight' : 'in the night of ' . self::day( $time );
	}

	/**
	 * Known holes that GuardNgin closes by itself: the plugins. Nobody has to do anything about them. // lane 157
	 *
	 * @return array Plugin => row of GuardNgin_Update_Plan::all().
	 */
	public static function mine() {
		$out = array();
		foreach ( self::rows( 'plugin' ) as $x ) {
			if ( $x['hole'] && in_array( $x['how'], array( 'auto', 'wait' ), true ) && ! GuardNgin_Update_Holes::late( $x ) ) {
				$out[ $x['name'] ] = $x;
			}
		}
		return $out;
	}

	/**
	 * Button for an update.
	 *
	 * @param array $x     Row.
	 * @param bool  $small Beside the date of a hole that GuardNgin closes by itself. // lane 157
	 * @return array
	 */
	private static function button( $x, $small = false ) {
		$ask  = $x['title'] . ' ' . $x['to'] . ' comes in place of ' . $x['from'] . '. ';
		$lost = self::lost( $x );
		$ask .= '' === $lost ? '' : 'Look first: ' . $lost . '. GuardNgin keeps the old folder, with all of its files, for ' . GuardNgin_Update::DAYS . ' days, or until the next update of this ' . $x['kind'] . '. ';
		$woo  = $x['hole'] && GuardNgin_Update_Steps::WOO === $x['name']; // lane 157: then the change of the database has its own button.
		if ( $woo ) {
			$ask .= 'The shop is closed for about half a minute, and nobody can buy then. When WooCommerce has to change its database after it, GuardNgin shows a button for that: it has no way back, except with a backup.';
		} elseif ( GuardNgin_Update_Rocket::is( $x ) ) {
			$ask .= 'Visitors see your page for updates for about half a minute. After that GuardNgin makes the saved pages new, one by one, so that the server does not have to make all of them at once.';
		} elseif ( ! GuardNgin_Update_Steps::has( $x ) ) {
			$ask .= 'Visitors see your page for updates for about half a minute.';
		} elseif ( 'woocommerce' === $x['folder'] ) {
			$ask .= 'It changes the database too. The shop is closed for one or two minutes, at most four, and nobody can buy then: do it when few people buy. When the change of the database needs more than a minute, the shop opens again and WooCommerce does that part by itself some minutes later.';
		} else {
			$ask .= 'It changes the database too. Visitors see your page for updates for one or two minutes, at most four. When the change of the database needs more than a minute, the website opens again and ' . $x['title'] . ' does that part by itself some minutes later.';
		}
		$ask .= ' GuardNgin tests the website after it and brings ' . $x['from'] . ' back when something is missing. Look at the website afterwards, also on a phone.'; // join 1.7.0: short.
		if ( ! $woo && GuardNgin_Update_Steps::has( $x ) ) {
			$ask .= ' Later than that, when the data are changed, nobody can go back to version ' . $x['from'] . ' any more, except with a backup.';
		}
		if ( '' !== $x['unfit'] ) {
			$ask .= ' Look first: ' . $x['unfit'] . '.';
		}
		if ( ( isset( GuardNgin_Update_Plan::CAREFUL[ $x['folder'] ] ) && GuardNgin_Update_Plan::is_big( $x['from'], $x['to'] ) ) || GuardNgin_Update_Plan::is_first( $x['folder'], $x['from'], $x['to'] ) ) {
			$ask .= ' This is a big new version' . ( 'woocommerce' === $x['folder'] ? ', so buy something as a test too.' : ', so look at more than the home page.' );
		}
		// The click knows from the last word what this question has said. Is something else true now, GuardNgin says it, and wants a second click.
		$how  = isset( GuardNgin_Update_Same::WHY[ $x['source'] ] ) ? $x['source'] : 'same';
		$sign = GuardNgin_Update_Same::sign( $how, $x['what'], empty( $x['others'] ) ? '' : $x['others'] );
		$seen = '' === $sign || 'plugin' !== $x['kind'] ? '' : '|seen-' . GuardNgin_Update_Same::mark( $sign );
		// lane 157: the reasons that stand beside the big button. The small one is only there without any. Something else than these, and the click installs nothing, see refused().
		$told = $x['hole'] && 'plugin' === $x['kind'] ? implode( '-', array_keys( GuardNgin_Update_Holes::stops() ) ) : '';
		return array( 'item' => 'install|' . $x['kind'] . ':' . $x['name'] . $seen . ( '' === $told ? '' : '|told-' . $told ), 'text' => $small ? 'Update now' : 'Update ' . $x['title'] . ' now' /* join 1.7.0: on a phone in one line */, 'confirm' => $ask ) + ( $small ? array( 'about' => $x['title'] . ' ' . $x['to'] ) : array() );
	}

	/**
	 * The point about new versions of plugins or themes: only what a person has to decide stays in it.
	 *
	 * @param string     $kind plugin or theme.
	 * @param array|null $item The point as the check has made it.
	 * @return array Points.
	 */
	public static function offers( $kind, $item ) {
		$t = 'GuardNgin_Tools';
		if ( ! $item || 'ask' !== $item['status'] ) {
			return array( $item );
		}
		$why  = array();
		$more = array();
		$left = 0;
		$else = 0;
		$hole = 0;
		foreach ( self::rows( $kind ) as $x ) {
			if ( $x['vault'] || $x['own'] ) {
				++$else; // lane less-notices: GuardNgin and Form Vault are our work, never one for the reader. See more().
			} elseif ( 'click' === $x['how'] && $x['hole'] ) {
				++$hole; // It has a point of its own with the same button, under "Needs you now".
			} elseif ( 'click' === $x['how'] ) {
				$why[ $x['why'] ][] = self::line( $x );
				$more[]             = self::button( $x );
				++$left;
			} elseif ( 'cannot' === $x['how'] && '' === $x['refused'] ) {
				$why[ $x['why'] ][] = self::line( $x );
				++$left;
			} else {
				++$else;
			}
		}
		$name = 'plugin' === $kind ? 'plugin' : 'theme';
		if ( ! $left ) {
			// Everything is in another point: installed by itself, put back, or without a licence.
			return $else || $hole ? array( $t::item( $item['id'], 'ok', 'No ' . ( $hole ? 'other ' : '' ) . $name . ' update that a person must install' ) ) : array( $item );
		}
		$say = array();
		foreach ( $why as $reason => $names ) {
			$say[] = $t::join( $names, 12 ) . '.' . ( GuardNgin_Update_Plan::OFF === $reason ? '' : ' Why not by itself: ' . $reason . '.' ); // join 1.7.0: updates-auto says it once.
		}
		$say[] = $more ? 'GuardNgin tests the website after each update and takes it back when something is missing.' : 'Update one at a time and look at the site after each one.';
		// The makers that do not say what they need are named by the check itself. Lane less-notices: only for what is still in this point.
		$note = strpos( $item['detail'], ' Not known which PHP' );
		if ( false !== $note && preg_match( '~^(.*?: )(.*)\.$~s', substr( $item['detail'], $note ), $m ) ) {
			$text  = implode( ' ', $say );
			$names = array_filter( explode( ', ', $m[2] ), static function ( $name ) use ( $text ) {
				return false !== strpos( $text, substr( $name, 0, (int) strrpos( $name, ' ' ) ) . ' ' );
			} );
			$item['detail'] = substr( $item['detail'], 0, $note ) . ( $names ? $m[1] . implode( ', ', $names ) . '.' : '' );
			$note           = $names ? $note : false;
		}
		return array( array( 'title' => ucfirst( $name ) . ' updates: ' . $left, 'detail' => implode( ' ', $say ) . ( false === $note ? '' : substr( $item['detail'], $note ) ), 'update' => array_slice( $more, 0, self::BUTTONS ) ) + ( $more ? array( 'who' => 'you' ) : array() ) + $item );
	}

	/**
	 * A known hole: does GuardNgin close it by itself? // lane 157: rewritten, for the version that was chosen for the hole.
	 *
	 * @param array $item Point.
	 * @param array $hole Row of GuardNgin_Holes::compare(), with fit: what the check says about PHP and WordPress.
	 * @return array
	 */
	public static function hole( $item, $hole ) {
		$x = null;
		foreach ( 'core' === $hole['kind'] ? array() : self::rows( $hole['kind'] ) as $row ) {
			$x = $x || ! $row['hole'] || $row['closes'] !== $hole['slug'] ? $x : $row;
		}
		$file = 'plugin' === $hole['kind'] && isset( $hole['file'] ) ? $hole['file'] : '';
		if ( '' !== $file && ( $x ? $x['goes'] : GuardNgin_Goes::soon( $file, GuardNgin_Update_Plan::HOLE_DAYS ) ) ) {
			// join holes: the point of GuardNgin_Goes says when. Without a version that could be installed, there is nothing better to do meanwhile.
			$item['status'] = 'info';
			$item['who']    = 'team';
			$item['detail'] = 'GuardNgin deletes this plugin by itself, so it does not update it first. ' . trim( preg_replace( '~ (?:Version \S+ is ready: Dashboard > Updates\.|WordPress does not offer it here\.|Switch it off or replace it\.).*$~s', '', $item['detail'] ) );
			return $item;
		}
		if ( ! $x ) {
			// There is no version to install. Only for a plugin that is bought, a person can get one.
			$paid = ' WordPress does not offer it here. Get it from the maker, or switch this off.';
			$none = ' Switch it off or replace it.';
			$say  = '';
			// Is there no good version anywhere? Also when the newest one on wordpress.org still has the hole.
			$open = '' === (string) $hole['fix'] || ( $hole['after'] && ! empty( $hole['org'] ) );
			if ( strpos( $item['detail'], $paid ) && ! $open ) {
				$say = self::licence( $file, $hole['fix'] );
			} elseif ( strpos( $item['detail'], $paid ) || strpos( $item['detail'], $none ) ) {
				$say = 'Next step: look for another plugin that does the same.';
			}
			return '' === $say ? $item : self::stuck( $item, $file, $hole['name'], $say, str_replace( array( $paid, $none ), '', $item['detail'] ), $open );
		}
		// The way through WordPress' own page has no way back, and it installs the newest version.
		$rest = trim( str_replace( ' Version ' . $hole['new'] . ' is ready: Dashboard > Updates. Backup first.' . ( isset( $hole['fit'] ) ? $hole['fit'] : '' ), '', $item['detail'] ) );
		if ( 'theme' === $x['kind'] && ! GuardNgin_Way_Home::$all && in_array( $x['how'], array( 'auto', 'click', 'wait' ), true ) ) {
			return array( 'who' => 'you' ) + $item; // No button for a theme, until 1.7.0: a new version can change how the whole website looks.
		}
		if ( 'plugin' === $x['kind'] && isset( self::mine()[ $x['name'] ] ) ) {
			// Not hidden: it is a point until the version is there. When it takes too long, a person has to look.
			$item['status'] = 'info';
			// soon: when, for the overview. 0 = something unusual holds it up, and only then the reason stands here. The rule is in closing().
			$item['soon']   = (int) ( GuardNgin_Update_Holes::turns( self::rows( 'plugin' ) ) + array( $x['name'] => 0 ) )[ $x['name'] ];
			$item['detail'] = 'GuardNgin updates it ' . ( 'ask' === $x['goal'] ? '' : 'to ' . $x['to'] . ' ' ) . ( $item['soon'] ? self::night( $item['soon'] ) : 'later, because ' . GuardNgin_Update_Holes::why( $x ) ) . '. ' . str_replace( 'Solved in version ' . $x['to'] . '.', '', $rest );
			$item['detail'] = trim( str_replace( '  ', ' ', $item['detail'] ) );
			return $item + ( GuardNgin_Update_Holes::at_once( $x ) ? array( 'update' => array( self::button( $x, true ) ) ) : array() );
		}
		if ( in_array( $x['how'], array( 'auto', 'click', 'wait' ), true ) ) {
			$why            = 'auto' === $x['how'] || ! empty( $x['night'] ) ? 'it did not happen in the last ' . GuardNgin_Update_Plan::HOLE_DAYS . ' nights. Perhaps the timer of the website does not run, or somebody is at work every night' : $x['why'];
			$also           = array_diff( GuardNgin_Update_Holes::stops(), array( $why ) ); // The click asks for these too.
			$why           .= $also ? '. Also: ' . implode( '. ', $also ) : '';
			$first          = GuardNgin_Update_Plan::LATER['large'] === $x['why'] ? 'Make a complete backup first. Then press' : 'Press'; // Without one the button says no.
			$item['detail'] = $first . ' the button: GuardNgin installs version ' . $x['to'] . ', looks at the website, and takes it back when something is missing. Why not by itself: ' . $why . '. ' . $rest;
			$item['update'] = array( self::button( $x ) );
			$item['who']    = 'you';
			return $item;
		}
		if ( 'own' === $x['how'] ) {
			return $item;
		}
		if ( 'bad' === $x['how'] ) {
			$say = 'Version ' . $x['to'] . ' did not work on this website: ' . $x['why'] . '. So version ' . $x['from'] . ' is still there, with the hole. Next step: try the update on a copy of the website, and ask the maker.';
		} elseif ( 'paid' === $x['how'] ) {
			$say = self::licence( $x['name'], $hole['fix'] );
		} else {
			$say = 'GuardNgin cannot install version ' . $x['to'] . ': ' . $x['why'] . '.' . ( false === strpos( $x['why'], ' needs PHP ' ) ? '' : ' Next step: ask the hosting company for the newer PHP.' );
		}
		return self::stuck( $item, 'plugin' === $x['kind'] ? $x['name'] : '', $x['title'], $say, $rest );
	}

	/**
	 * A new version exists, and WordPress has no package of it. Who can do what? // lane 157
	 *
	 * @param string $file Plugin. Empty = a theme.
	 * @param string $fix  Version that closes the hole.
	 * @return string Sentences.
	 */
	private static function licence( $file, $fix ) {
		return GuardNgin_Update_Rocket::FILE === $file ? GuardNgin_Update_Rocket::licence( $fix ) : 'WordPress does not offer it here. Get it from the maker, and install it under ' . ( '' === $file ? 'Appearance > Themes' : 'Plugins' ) . ' after a backup.';
	}

	/**
	 * Nobody can install a good version now. Then a person can switch the plugin off. GuardNgin never does that by itself: what the plugin
	 * does on the website is gone then. A page cache is not even offered for it. // lane 157
	 *
	 * @param array  $item  Point.
	 * @param string $file  Plugin. Empty = a theme.
	 * @param string $title Its name.
	 * @param string $say   Why, and the next step.
	 * @param string $rest  What else is known about the hole.
	 * @param bool   $open  Is there no good version anywhere?
	 * @return array
	 */
	private static function stuck( $item, $file, $title, $say, $rest, $open = false ) {
		$item['detail'] = $say . ' ' . trim( $rest );
		if ( '' === $file ) {
			return $item;
		}
		$on = GuardNgin_Tools::active( $file );
		if ( $on && in_array( $file, GuardNgin_Update_Holes::CACHES, true ) ) {
			$stay = ' Do not switch ' . $title . ' off: without saved pages the server has much more work with every visit, and the website can break off.';
			if ( $open ) {
				// Nobody can do anything now. The list of holes and the new versions are asked for every night.
				$item['status'] = 'info';
				$item['who']    = 'team';
				$item['detail'] = trim( $rest ) . ' GuardNgin looks again every night, and says here what to do when there is a good version.' . $stay;
				return $item;
			}
			// A good version exists. Somebody can get it, so it is a point for a person, with the one next step.
			$item['who']    = 'you';
			$item['detail'] = $say . $stay . ' ' . trim( $rest );
			return $item;
		}
		if ( ! $on ) {
			$item['detail'] = $say . ' It is switched off, but its files can still be attacked. When nobody needs it, delete it under Plugins. ' . trim( $rest );
			return $item;
		}
		if ( '' !== GuardNgin_Update_Holes::firm( $file ) ) {
			return $item;
		}
		$item['detail'] = $say . ' Or press the button to switch it off until there is a good version. ' . trim( $rest );
		$item['update']  = array( array( 'item' => 'off|plugin:' . $file, 'text' => 'Switch ' . $title . ' off', 'confirm' => 'Switch ' . $title . ' off now? What it does on the website stops, such as a form or a part of a page. Its settings stay. GuardNgin looks at the pages before and after, and switches it on again when something is missing. It cannot see everything: have a look at the website after it.' ) );
		$item['who']     = 'you';
		return $item;
	}

	/**
	 * All points around known holes: the switch, what was updated and can go back, and what is not finished. // lane 157
	 *
	 * @return array
	 */
	public static function holes() {
		// With the normal updates the others come from more().
		return array_merge( array( self::closing() ), GuardNgin_Update_Rocket::points(), GuardNgin_Way_Home::$all ? array() : array_merge( self::slow(), self::steps(), self::done() ) );
	}

	/**
	 * Does GuardNgin close known holes by itself here? With the switch. // lane 157
	 *
	 * @return array
	 */
	private static function closing() {
		$t    = 'GuardNgin_Tools';
		$id   = 'updates-close-holes';
		$team = array( 'who' => 'team' );
		if ( ! GuardNgin_Update_Holes::is_on() ) {
			return $t::item( $id, 'info', 'GuardNgin does not close known security holes by itself on this website', 'A person has switched it off. Each known hole has a button, and a person presses it.' ) + array( 'update' => array( array( 'item' => 'holes|on', 'text' => 'Close known holes by itself', 'confirm' => 'Close known holes by itself? GuardNgin then installs a new version at night when it closes a known security hole, one after the other. It takes the smallest version without a known hole, also when that is a big new version. It looks at the pages before and after, and takes the update back when something is missing.' ) ) ) + $team;
		}
		$off   = array( 'update' => array( array( 'item' => 'holes|off', 'text' => 'Switch this off', 'confirm' => 'Leave known holes to a person? GuardNgin then installs no new version by itself on this website. Somebody has to look at this page every day, and press the button when there is a hole. It stays like this after every update of GuardNgin.' ) ) );
		$block = GuardNgin_Update_Plan::blocked();
		$block = '' === $block && is_multisite() ? 'in a network of websites a person looks at each of them afterwards' : $block;
		if ( '' !== $block ) {
			return $t::item( $id, 'info', 'GuardNgin cannot close known security holes by itself here', 'The reason: ' . $block . '.' ) + $off + $team;
		}
		$gate = GuardNgin_Update_Holes::gate();
		// The rule, once: the points of the holes say only when.
		$say  = 'It closes up to ' . GuardNgin_Update_Holes::A_NIGHT . ' in one night, and WooCommerce and WP Rocket each get a night of their own. It looks at the pages before and after, and takes the update back when something is missing.';
		if ( '' !== $gate['click'] ) {
			return $t::item( $id, 'info', 'A person has to close known security holes here at this moment', 'The reason: ' . $gate['click'] . '. Without that, GuardNgin does it by itself.' ) + $off + $team;
		}
		$say .= '' === $gate['wait'] ? '' : ' It waits at this moment, because ' . $gate['wait'] . '.';
		return $t::item( $id, '' === $gate['wait'] ? 'ok' : 'info', 'GuardNgin closes known security holes by itself', $say . GuardNgin_Update_Calm::said() ) + $off + ( '' === $gate['wait'] ? array() : $team );
	}

	/**
	 * The page is older than the click: is there now something against this update that did not stand beside the button? // lane 157
	 *
	 * @param string $told What stood there: names of GuardNgin_Update_Holes::stops() with - between them.
	 * @return string What is wrong and what to do. Empty = nothing.
	 */
	private static function refused( $told ) {
		GuardNgin_Update_Holes::forget();
		$todo = array(
			'memory' => 'The area "PHP" says what to do. After that press "Check and fix", and then this button again.',
			'error'  => 'Press the button again tomorrow.',
			'breaks' => 'Press the button again in an hour.',
			'backup' => 'Make a complete backup in UpdraftPlus and wait until it is finished. Then press the button again.',
		);
		$say  = array();
		foreach ( array_diff_key( GuardNgin_Update_Holes::stops(), array_flip( explode( '-', $told ) ) ) as $name => $why ) {
			$say[] = ucfirst( $why ) . '. ' . $todo[ $name ];
		}
		return $say ? 'Nothing was installed. ' . implode( ' ', $say ) : '';
	}

	/**
	 * All other points about updates.
	 *
	 * @return array
	 */
	public static function more() {
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$rows = array_merge( self::rows( 'plugin' ), self::rows( 'theme' ) );
		$on   = GuardNgin_Update_Plan::is_on();
		$team = array( 'who' => 'team' );
		$by   = array( 'auto' => array(), 'wait' => array(), 'bad' => array(), 'paid' => array() );
		foreach ( $rows as $x ) {
			if ( $x['vault'] && in_array( $x['how'], array( 'click', 'cannot' ), true ) ) { // lane less-notices.
				$out[] = $t::item( 'updates-vault', 'info', 'The update of Form Vault waits for a person: ' . $x['from'] . ' > ' . $x['to'], 'The reason: ' . $x['why'] . '.' ) + $team;
			}
			$by[ $x['how'] ][] = in_array( $x['how'], array( 'auto', 'wait' ), true ) ? $x : self::line( $x ) . ( 'bad' === $x['how'] ? ': ' . $x['why'] : '' );
		}
		$others = GuardNgin_Update_Plan::others();
		$lists  = ! empty( GuardNgin_Update_Plan::settings()['lists'] );
		$back   = $lists ? array( 'update' => array( array( 'item' => 'together|', 'text' => 'Let WordPress update by itself again', 'confirm' => 'WordPress then installs new versions at any time, without tests and without a way back. Do it?' ) ) ) : array();
		$block  = GuardNgin_Update_Plan::blocked();
		$soon   = array_merge( $by['auto'], $by['wait'] );
		if ( '' !== $block ) {
			$out[] = $t::item( 'updates-way-back', 'info', 'GuardNgin cannot install updates here', 'The reason: ' . $block . '. Updates are installed under Plugins, one by one, after a backup.' ) + $team;
		} elseif ( ! $on ) {
			$wp    = array_merge( $others['list'], $others['forced'] );
			$out[] = $t::item( 'updates-auto', 'info', GuardNgin_Update_Plan::OFF, 'Somebody has switched it off. ' . ( $wp ? 'WordPress installs these by itself, without a way back: ' . $t::join( array_values( $wp ), 12 ) . '.' : 'A person installs them with a button of GuardNgin.' ) ) + $back + $team;
		} elseif ( ! GuardNgin_Update_Plan::knows_night() ) {
			$out[] = $t::item( 'updates-auto', 'info', 'Nobody knows when it is night at this website', 'So GuardNgin installs no updates by itself. Choose the city: Settings > General > Timezone.' ) + $team;
		} elseif ( $soon ) {
			$out[] = $t::item( 'updates-auto', 'info', 'Updates that GuardNgin installs by itself: ' . count( $soon ), self::plan( $soon ) . GuardNgin_Update_Calm::said() ) + $back;
		} elseif ( GuardNgin_Update_Plan::is_shop() ) {
			$out[] = $t::item( 'updates-auto', 'info', 'A person installs the updates of this website', ( 'WooCommerce' === GuardNgin_Update_Plan::shop() && 'unknown' === GuardNgin_Sells::kind() ? 'GuardNgin does not know yet whether people can buy here, so this website counts as a shop (WooCommerce)' : 'People buy, book, pay or have a membership here (' . GuardNgin_Update_Plan::shop() . ')' ) . ', and nobody can try that at night. So GuardNgin installs nothing by itself' . ( GuardNgin_Update_Holes::is_on() ? ', except a version that closes a known hole' : ', also no version that closes a known hole' ) . '. Each update has a button: GuardNgin looks at the pages after it, and takes the update back when something is missing.' ) + $back + $team;
		} else {
			$out[] = $t::item( 'updates-auto', 'ok', 'GuardNgin installs new versions by itself', ( 'At night, when they are ' . GuardNgin_Update_Plan::AGE . ' days old. A version that closes a known hole comes in the next night.' ) . ' Nothing is waiting.' ) + $back;
		}
		if ( $by['bad'] ) {
			$out[] = $t::item( 'updates-put-back', 'info', 'New versions that GuardNgin does not install here: ' . count( $by['bad'] ), $t::join( $by['bad'], 6 ) . '. The version before is there, and the website works. GuardNgin waits for the next version.' ) + $team;
		}
		if ( $by['paid'] ) {
			$out[] = $t::item( 'updates-paid', 'ask', 'New versions that need a licence: ' . count( $by['paid'] ), $t::join( $by['paid'], 12 ) . '. The maker gives them only with a valid licence. Enter it in the settings of the plugin, or install the new version by hand.' ) + $team;
		}
		if ( $on && $others['list'] ) {
			$out[] = $t::item( 'updates-others', 'ask', 'WordPress installs the same updates by itself: ' . count( $others['list'] ), $t::join( array_values( $others['list'] ), 12 ) . '. It does that at any time, without tests and without a way back. Press the button, then only GuardNgin does it.' ) + array( 'update' => array( array( 'item' => 'alone|', 'text' => 'Let only GuardNgin update', 'confirm' => 'Switch the automatic updates of WordPress for plugins and themes off? GuardNgin installs them. WordPress itself still gets its small updates.' ) ) );
		}
		if ( $on && $others['forced'] ) {
			$out[] = $t::item( 'updates-others-forced', 'info', 'Something else installs the same updates by itself: ' . count( $others['forced'] ), $t::join( array_values( $others['forced'] ), 12 ) . '. Another plugin decides that, such as Easy Updates Manager, or a line in the code of this website. Switch it off there: it has no way back.' ) + $team;
		}
		return array_merge( $out, self::slow(), self::steps(), self::done() );
	}

	/**
	 * join 1.7.0: the website was too slow to test a new version, on two days or more. One such night can be a backup that ran at the same
	 * time. What was updated later, or is longer ago than 30 days, does not count.
	 *
	 * @return array
	 */
	private static function slow() {
		$list = array();
		foreach ( GuardNgin_Window::log() as $l ) {
			$key = $l['kind'] . ':' . $l['name'];
			if ( 'updated' === $l['result'] ) {
				unset( $list[ $key ] );
			} elseif ( ! empty( $l['slow'] ) && 'unready' !== $l['slow'] && empty( $l['undo'] ) && $l['start'] > time() - 30 * DAY_IN_SECONDS ) {
				$list[ $key ][ $l['start'] ] = $l['title'] . ' ' . $l['from'] . ' > ' . $l['to'] . ' (' . wp_date( 'Y-m-d', $l['start'] ) . ')';
			}
		}
		$all = array();
		foreach ( $list as $lines ) {
			$all += $lines;
		}
		ksort( $all );
		$days = 0;
		$last = 0;
		foreach ( array_keys( $all ) as $time ) {
			$days += $time > $last + 12 * HOUR_IN_SECONDS ? 1 : 0; // One night can have two dates.
			$last  = $time;
		}
		if ( $days < 2 ) {
			return array();
		}
		$aios = class_exists( 'GuardNgin_Own_Address', false ) && GuardNgin_Own_Address::slows( false ) ? ' All-In-One Security makes every own request of this server slower, see the point about it: do that first.' : '';
		return array( GuardNgin_Tools::item( 'updates-slow', 'info', 'The website was too slow for updates on ' . $days . ' days', GuardNgin_Tools::join( array_values( $all ), 6 ) . '. The pages needed too long in the test after the update, so GuardNgin put the version before back.' . ( $aios ? $aios : ' Look at what runs at these hours, such as a backup, and ask the hosting company.' ) . ' GuardNgin tries again after 7 days.' ) + array( 'who' => 'team' ) );
	}

	/**
	 * Steps in the database that are not done.
	 *
	 * @return array
	 */
	private static function steps() {
		$t    = 'GuardNgin_Tools';
		$out  = array();
		$shop = GuardNgin_Update_Plan::is_shop();
		$self = GuardNgin_Update_Plan::is_on() && ! is_multisite() && ! $shop;
		$ours = array_column( wp_list_filter( GuardNgin_Window::log(), array( 'kind' => 'plugin', 'result' => 'updated' ) ), 'name' ); // lane 157.
		foreach ( GuardNgin_Update_Steps::open() as $file => $x ) {
			$id = 'updates-step-' . dirname( $file );
			if ( ! GuardNgin_Way_Home::$all && ! in_array( $file, $ours, true ) ) {
				continue; // After normal updates a person looks, until 1.7.0.
			}
			if ( ! $x['late'] ) {
				continue; // It does that by itself after an update, and that takes some minutes.
			}
			$say = 'Its files have version ' . $x['version'] . ', its data in the database has version ' . $x['is'] . '.';
			if ( '' !== $x['bad'] ) {
				$out[] = $t::item( $id, 'info', 'The database step of ' . $x['title'] . ' did not work', $say . ' GuardNgin tried it: ' . $x['bad'] . '. The database is as before, and the website works.' ) + array( 'who' => 'team' );
			} elseif ( $self ) {
				$out[] = $t::item( $id, 'info', 'The database step of ' . $x['title'] . ' is not done yet', $say . ' GuardNgin does it by itself in the next night, with a copy of the tables.' . GuardNgin_Update_Calm::said() );
			} else {
				$out[] = $t::item( $id, 'ask', 'The database step of ' . $x['title'] . ' is not done', $say . ' Press the button when few people ' . ( $shop ? 'buy' : 'visit' ) . ': the website is closed for one or two minutes.' ) + array( 'update' => array( array( 'item' => 'step|' . $file, 'text' => 'Do it now, with a way back', 'confirm' => 'Change the database for ' . $x['title'] . ' ' . $x['version'] . ' now? Visitors see your page for updates until it is done. GuardNgin copies the tables before, and puts them back when something is wrong.' ) ) );
			}
		}
		return $out;
	}

	/**
	 * What GuardNgin has updated, with the way back for a person.
	 *
	 * @return array
	 */
	private static function done() {
		$t    = 'GuardNgin_Tools';
		$list = array();
		$more = array();
		foreach ( GuardNgin_Update_Undo::all() as $id => $l ) {
			$list[] = $l['title'] . ' ' . $l['from'] . ' > ' . $l['to'] . ' (' . wp_date( 'Y-m-d', $l['end'] ) . ')';
			if ( GuardNgin_Update_Undo::changed( $l ) ) {
				continue; // The older version cannot read the data any more.
			}
			$more[] = array( 'item' => 'undo|' . $id, 'text' => 'Put ' . $l['title'] . ' ' . $l['from'] . ' back', 'confirm' => 'Put version ' . $l['from'] . ' of ' . $l['title'] . ' back?' . ( empty( $l['hole'] ) ? '' : ' That version has the known security hole that the update has closed.' ) . ' Only its files: orders, enquiries and pages stay as they are. Files that were written into its folder after the update are lost. GuardNgin opens the pages before and after.' . ( GuardNgin_Update_Rocket::FILE === $l['name'] ? ' After that it makes the saved pages new, one by one, so that the server does not have to make all of them at once.' : '' ) );
		}
		return $list ? array( $t::item( 'updates-done', 'ok', 'Updated by GuardNgin: ' . count( $list ), $t::join( $list, 12 ) . '. ' . GuardNgin_Update_Parts::TOLD . ' The old folder, with every file that was in it, is kept for ' . GuardNgin_Update::DAYS . ' days, or until the next update of the same plugin or theme.' ) + ( $more ? array( 'update' => array_slice( $more, 0, self::BUTTONS ) ) : array() ) ) : array();
	}

	/**
	 * The page lost the answer to press(), because the web server did not wait so long. What became of it?
	 *
	 * @param string $what do|name.
	 * @return array|null See press().
	 */
	public static function after( $what ) {
		$job  = GuardNgin_Update::job();
		$log  = GuardNgin_Window::log();
		$line = $log ? end( $log ) : null;
		$one  = preg_replace( '~(?:\|(?:seen|told)-[\w-]+)+$~D', '', $what );
		if ( ! $line || $line['end'] < time() - 15 * MINUTE_IN_SECONDS || ( $job && 'install|' . $job['kind'] . ':' . $job['name'] === $one ) ) {
			return self::press( $what );
		}
		if ( 'install|' . $line['kind'] . ':' . $line['name'] === $one ) {
			return GuardNgin_Update::told( $line );
		}
		return 0 === strpos( $what, 'step|' ) || 0 === strpos( $what, 'undo|' ) ? array( 'ok' => 'updated' === $line['result'], 'message' => 'updated' === $line['result'] ? 0 === strpos( $what, 'undo|' ) ? 'It is done, and the pages open without an error. Please have a look at the website.' : 'It is done. ' . GuardNgin_Update_Parts::TOLD : 'It did not work: ' . $line['why'] . '. The website is as before.' ) : self::press( $what );
	}

	/**
	 * A person pressed one of the buttons.
	 *
	 * @param string $what do|name.
	 * @param string $by   person or command.
	 * @return array|null ok, message. Null = there is more to do, ask again.
	 */
	public static function press( $what, $by = 'person' ) {
		list( $do, $name ) = array_pad( explode( '|', $what, 2 ), 2, '' );
		self::forget();
		// lane 157.
		if ( 'holes' === $do && in_array( $name, array( 'on', 'off' ), true ) ) {
			$ok = GuardNgin_Update_Holes::turn( 'on' === $name );
			GuardNgin_Update_Holes::waits();
			return array( 'ok' => $ok, 'message' => $ok ? ( 'on' === $name ? 'GuardNgin closes known security holes by itself from now on.' : 'GuardNgin does not close known security holes by itself any more.' ) : 'The database did not keep the new setting.' );
		}
		if ( 'off' === $do && 0 === strpos( $name, 'plugin:' ) ) {
			return GuardNgin_Update_Holes::off( substr( $name, strlen( 'plugin:' ) ) );
		}
		if ( ( 'alone' === $do || 'together' === $do ) && ! GuardNgin_Way_Home::$all ) {
			return array( 'ok' => false, 'message' => 'This version of GuardNgin does not change the automatic updates of WordPress. Nothing has changed.' ); // As on the command line.
		}
		if ( 'alone' === $do || 'together' === $do ) {
			$ok = GuardNgin_Update_Plan::alone( 'alone' === $do );
			return array( 'ok' => $ok, 'message' => $ok ? ( 'alone' === $do ? 'WordPress does not update plugins and themes by itself any more.' : 'WordPress updates plugins and themes by itself again.' ) : 'WordPress did not keep the new setting.' );
		}
		if ( 'step' === $do && isset( GuardNgin_Update_Steps::ALL[ $name ] ) ) {
			return GuardNgin_Update_Steps::run( $name, $by );
		}
		if ( 'undo' === $do ) {
			return GuardNgin_Update_Undo::run( $name, $by );
		}
		if ( 'install' === $do && preg_match( '~^(plugin|theme):(.+?)(?:\|seen-(\w+))?(?:\|told-([a-z-]+))?$~D', $name, $m ) ) {
			if ( 'theme' === $m[1] && ! GuardNgin_Way_Home::$all ) { // lane 157.
				return array( 'ok' => false, 'message' => 'This version of GuardNgin installs no themes. Do it under Dashboard > Updates, after a backup.' );
			}
			// lane 157: does it close a known hole? Then it gets the version that was chosen for it. Asked only at the start.
			$job   = GuardNgin_Update::job();
			$hole  = $job && $job['kind'] === $m[1] && $job['name'] === $m[2] ? ! empty( $job['hole'] ) : null;
			$going = null !== $hole && $job['begun'] > time() - GuardNgin_Update::OLD; // An older one begins again.
			foreach ( null === $hole ? self::rows( $m[1] ) : array() as $x ) {
				$hole = $x['name'] === $m[2] ? $x['hole'] : $hole;
			}
			if ( ! $hole && ! GuardNgin_Way_Home::$all ) {
				return array( 'ok' => false, 'message' => 'This version closes no known security hole. Install it under Plugins, after a backup.' );
			}
			$no = $hole && 'person' === $by && 'plugin' === $m[1] && ! $going ? self::refused( isset( $m[4] ) ? $m[4] : '' ) : '';
			if ( '' !== $no ) {
				return array( 'ok' => false, 'message' => $no );
			}
			$why = GuardNgin_Update::start( $m[1], $m[2], $by, (bool) $hole, isset( $m[3] ) ? $m[3] : '' );
			return '' === $why ? GuardNgin_Update::work() : array( 'ok' => false, 'message' => 'This update cannot be made: ' . $why . '.' );
		}
		return array( 'ok' => false, 'message' => 'Nobody knows this button. Load the page again.' );
	}
}
