<?php
/**
 * Command line: wp guardngin updates status | holes | on | off | install | undo | step | alone | together | days | night
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Updates with a way back.
 */
class GuardNgin_Update_CLI {

	/**
	 * Normal updates come with a later version. // lane 157
	 */
	private function later() {
		GuardNgin_Way_Home::$all || WP_CLI::error( 'This version of GuardNgin installs only versions that close a known security hole. The switch for that: updates holes on, or updates holes off.' );
	}

	/**
	 * Does GuardNgin close known security holes by itself? It is on at the beginning. Switched off, it stays off, also after every update
	 * of GuardNgin. // lane 157
	 *
	 * ## OPTIONS
	 *
	 * [<switch>]
	 * : on or off. Without it: how it is.
	 * ---
	 * options:
	 *   - on
	 *   - off
	 * ---
	 *
	 * @param array $args Arguments.
	 */
	public function holes( $args ) {
		if ( $args ) {
			$this->press( 'holes|' . $args[0] );
			return;
		}
		GuardNgin_Way_Home::load();
		WP_CLI::line( $this->closing() );
	}

	/**
	 * One line about the switch. // lane 157
	 *
	 * @return string
	 */
	private function closing() {
		$gate = GuardNgin_Update_Holes::gate();
		if ( ! GuardNgin_Update_Holes::is_on() ) {
			return 'Known holes by itself: off';
		}
		return 'Known holes by itself: on' . ( '' === $gate['click'] ? '' : ', but a person has to do it: ' . $gate['click'] ) . ( '' === $gate['wait'] ? '' : ', waits: ' . $gate['wait'] );
	}

	/**
	 * What is new, and what happens to it.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * @param array $args  Not used.
	 * @param array $assoc Options.
	 */
	public function status( $args, $assoc ) {
		GuardNgin_Way_Home::load();
		$rows = array();
		foreach ( GuardNgin_Update_Plan::all() as $x ) {
			$rows[] = array( 'item' => $x['kind'] . ':' . $x['name'], 'from' => $x['from'], 'to' => $x['to'], 'hole' => $x['hole'] ? 'yes' : '', 'since' => wp_date( 'Y-m-d', $x['since'] ), 'what' => $x['how'], 'why' => $x['why'] );
		}
		$site = GuardNgin_Update_Plan::site();
		if ( isset( $assoc['format'] ) && 'json' === $assoc['format'] ) {
			WP_CLI::line( wp_json_encode( array( 'on' => $site['on'], 'holes' => array( 'on' => GuardNgin_Update_Holes::is_on() ) + GuardNgin_Update_Holes::gate(), 'shop' => $site['shop'], 'blocked' => $site['blocked'], 'day' => $site['day'], 'updates' => $rows, 'steps' => GuardNgin_Update_Steps::open(), 'log' => GuardNgin_Window::log() ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		WP_CLI::line( $this->closing() ); // lane 157.
		$pages = GuardNgin_Update_Rocket::now();
		$pages && WP_CLI::line( 'Saved pages of WP Rocket are made new, done so far: ' . $pages['done'] );
		WP_CLI::line( 'Updates by itself: ' . ( $site['on'] ? 'on' : 'off' ) . ( $site['shop'] ? ', people buy, book, pay or have a membership here (' . $site['shop'] . ')' : '' ) . ( $site['day'] ? ', no updates today: ' . $site['day'] : '' ) . ( $site['blocked'] ? ', not possible: ' . $site['blocked'] : '' ) );
		$rows ? WP_CLI\Utils\format_items( 'table', $rows, array( 'item', 'from', 'to', 'hole', 'since', 'what', 'why' ) ) : WP_CLI::line( 'Nothing is new.' );
	}

	/**
	 * From now on GuardNgin installs updates by itself, at night.
	 */
	public function on() {
		GuardNgin_Way_Home::load();
		$this->later();
		GuardNgin_Update_Plan::turn( true );
		WP_CLI::success( 'GuardNgin installs updates by itself from now on.' );
	}

	/**
	 * GuardNgin does not install updates by itself any more.
	 */
	public function off() {
		GuardNgin_Way_Home::load();
		$this->later();
		GuardNgin_Update_Plan::turn( false );
		WP_CLI::success( 'GuardNgin does not install updates by itself any more.' );
	}

	/**
	 * Install one update now, with a way back.
	 *
	 * ## OPTIONS
	 *
	 * <item>
	 * : Such as plugin:contact-form-7/wp-contact-form-7.php or theme:Divi, see "status".
	 *
	 * @param array $args Arguments.
	 */
	public function install( $args ) {
		GuardNgin_Way_Home::load();
		foreach ( GuardNgin_Update_Plan::all() as $x ) {
			if ( $x['kind'] . ':' . $x['name'] !== $args[0] ) {
				continue;
			}
			$lost = GuardNgin_Update_Points::lost( $x );
			'' === $lost || WP_CLI::warning( 'Look first: ' . $lost . '.' );
			// lane 157: a click is stopped by these, the command line only says them.
			$stops = GuardNgin_Update_Holes::stops();
			$stops && WP_CLI::warning( ucfirst( implode( '. Also: ', $stops ) ) . '. This command goes on all the same.' );
		}
		WP_CLI::line( 'An update replaces the whole folder: every other file in it goes too. The old folder is kept for ' . GuardNgin_Update::DAYS . ' days, or until the next update of the same plugin or theme.' );
		$this->press( 'install|' . $args[0] );
	}

	/**
	 * Put the version before back. Only the files.
	 *
	 * ## OPTIONS
	 *
	 * [<item>]
	 * : Such as plugin:contact-form-7/wp-contact-form-7.php. Without it: the list.
	 *
	 * @param array $args Arguments.
	 */
	public function undo( $args ) {
		GuardNgin_Way_Home::load();
		foreach ( GuardNgin_Update_Undo::all() as $id => $l ) {
			if ( ! $args ) {
				WP_CLI::line( $l['kind'] . ':' . $l['name'] . '  ' . $l['to'] . ' > ' . $l['from'] );
			} elseif ( $l['kind'] . ':' . $l['name'] === $args[0] ) {
				$this->press( 'undo|' . $id );
				return;
			}
		}
		$args && WP_CLI::error( 'No version before is kept for this.' );
	}

	/**
	 * Do the database step of a plugin now, with a way back.
	 *
	 * ## OPTIONS
	 *
	 * <plugin>
	 * : woocommerce/woocommerce.php, elementor/elementor.php or elementor-pro/elementor-pro.php.
	 *
	 * @param array $args Arguments.
	 */
	public function step( $args ) {
		$this->press( 'step|' . $args[0] );
	}

	/**
	 * Switch the automatic updates of WordPress for plugins and themes off, so that only GuardNgin installs them.
	 */
	public function alone() {
		$this->later();
		$this->press( 'alone|' );
	}

	/**
	 * The automatic updates of WordPress as they were before "alone".
	 */
	public function together() {
		$this->later();
		$this->press( 'together|' );
	}

	/**
	 * Days without updates. A day that a person has set here also counts for known security holes. The days that every website has are only
	 * for normal updates.
	 *
	 * ## OPTIONS
	 *
	 * [--add=<day>]
	 * : Such as 11-11, 2027-02-05 or 12-20..12-31.
	 *
	 * [--name=<name>]
	 * : What it is, for --add.
	 *
	 * [--remove=<day>]
	 * : A day of this website.
	 *
	 * [--common=<on|off>]
	 * : With or without the days that every website has.
	 *
	 * @param array $args  Not used.
	 * @param array $assoc Options.
	 */
	public function days( $args, $assoc ) {
		GuardNgin_Way_Home::load();
		if ( isset( $assoc['common'] ) ) {
			$this->later(); // lane 157: not before the normal updates. The own days count for known holes already.
			GuardNgin_Update_Plan::common( 'off' !== $assoc['common'] );
		}
		foreach ( array( 'add' => isset( $assoc['name'] ) ? $assoc['name'] : 'a day without updates', 'remove' => '' ) as $do => $name ) {
			if ( isset( $assoc[ $do ] ) && ! GuardNgin_Update_Plan::day( $assoc[ $do ], $name ) ) {
				WP_CLI::error( 'This is no day: ' . $assoc[ $do ] . '. Write 11-11, 2027-02-05 or 12-20..12-31.' );
			}
		}
		foreach ( GuardNgin_Way_Home::$all ? GuardNgin_Update_Plan::days() : (array) GuardNgin_Update_Plan::settings()['days'] as $day => $name ) {
			WP_CLI::line( str_pad( $day, 24 ) . $name );
		}
	}

	/**
	 * Do now what the next night would do, whatever time it is. For a trial.
	 */
	public function night() {
		GuardNgin_Way_Home::load();
		if ( ! GuardNgin_Update_Plan::is_on() && ! GuardNgin_Update_Holes::is_on() ) {
			WP_CLI::error( 'The switch is off. Switch it on first: updates ' . ( GuardNgin_Way_Home::$all ? 'on' : 'holes on' ) );
		}
		GuardNgin_Update_Holes::look(); // lane 157: what the check does before the night.
		GuardNgin_Update_Holes::waits();
		$last = count( GuardNgin_Window::log() );
		do {
			$lock = GuardNgin_Runner::wait();
			$more = GuardNgin_Update_Night::work();
			GuardNgin_Lock::give( $lock );
		} while ( $more && $more < GuardNgin_Update_Calm::AGAIN );
		foreach ( array_slice( GuardNgin_Window::log(), $last ) as $l ) {
			WP_CLI::line( $l['result'] . ': ' . $l['title'] . ' ' . $l['from'] . ' > ' . $l['to'] . ( $l['why'] ? ' (' . $l['why'] . ')' : '' ) );
		}
		$more ? WP_CLI::warning( 'Nothing more now:' . GuardNgin_Update_Calm::said() ) : WP_CLI::success( 'The night is over.' );
	}

	/**
	 * Press a button until it is done.
	 *
	 * @param string $what See GuardNgin_Update_Points::press().
	 */
	private function press( $what ) {
		GuardNgin_Way_Home::load();
		do {
			// Never two at once: a person can have pressed the button in this moment.
			$lock = GuardNgin_Runner::wait();
			$r    = GuardNgin_Update_Points::press( $what, 'command' );
			GuardNgin_Lock::give( $lock );
			null === $r && sleep( 1 );
		} while ( null === $r );
		$r['ok'] ? WP_CLI::success( $r['message'] ) : WP_CLI::error( $r['message'] );
	}
}
