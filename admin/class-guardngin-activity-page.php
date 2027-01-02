<?php
/**
 * lane activity. The place "Activity log" in History: its words and drawings. The page itself is GuardNgin_History.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once GUARDNGIN_DIR . 'includes/class-guardngin-activities.php';

/**
 * Class GuardNgin_Activity_Page
 */
class GuardNgin_Activity_Page {

	/**
	 * What was done: filter, drawing, its words for one and for several. %s is the name, %k the kind of content, %n the number.
	 */
	const ACTS = array(
		'login'      => array( 'logins', 'person', 'Logged in', '' ),
		'login-no'   => array( 'logins', 'person', 'Wrong password', '' ),
		'logout'     => array( 'logins', 'person', 'Logged out', '' ),
		'logout-all' => array( 'logins', 'person', 'Everybody logged out', '' ), // join 1.7.0
		'locked'     => array( 'settings', 'settings', 'Emergency: registration and application passwords are off', '' ), // join 1.7.0
		'unlocked'   => array( 'settings', 'settings', 'Emergency is over: registration and application passwords are as before', '' ), // join 1.7.0
		'made'       => array( 'content', 'content', '%k added: %s', '%n %k added' ),
		'changed'    => array( 'content', 'content', '%k changed: %s', '%n %k changed' ),
		'published'  => array( 'content', 'content', '%k published: %s', '%n %k published' ),
		'hidden'     => array( 'content', 'content', '%k not public any more: %s', '%n %k not public any more' ),
		'trashed'    => array( 'content', 'content', '%k moved to the trash: %s', '%n %k moved to the trash' ),
		'back'       => array( 'content', 'content', '%k back from the trash: %s', '%n %k back from the trash' ),
		'gone'       => array( 'content', 'content', '%k deleted: %s', '%n %k deleted' ),
		'media-gone' => array( 'content', 'pictures', 'Media file deleted: %s', '%n media files deleted' ),
		'export'     => array( 'content', 'content', 'Content exported', '' ),
		'plugin-new' => array( 'plugins', 'changes', 'Plugin installed: %s', '%n plugins installed' ),
		'plugin-on'  => array( 'plugins', 'changes', 'Plugin switched on: %s', '%n plugins switched on' ),
		'plugin-off' => array( 'plugins', 'changes', 'Plugin switched off: %s', '%n plugins switched off' ),
		'plugin-gone' => array( 'plugins', 'changes', 'Plugin deleted: %s', '%n plugins deleted' ),
		'theme-new'  => array( 'plugins', 'changes', 'Theme installed: %s', '%n themes installed' ),
		'theme-on'   => array( 'plugins', 'changes', 'Theme switched on: %s', '%n themes switched on' ),
		'theme-gone' => array( 'plugins', 'changes', 'Theme deleted: %s', '%n themes deleted' ),
		'updated'    => array( 'plugins', 'updates', '%s updated', '%n updates' ),
		'put-back'   => array( 'plugins', 'updates', 'Version before put back: %s', '%n versions put back' ), // join 1.7.0
		'user-new'   => array( 'people', 'person', 'New user: %s', '%n new users' ),
		'user-role'  => array( 'people', 'person', 'New role: %s', '%n new roles' ),
		'user-email' => array( 'people', 'person', 'New email address: %s', '%n new email addresses' ),
		'password'   => array( 'people', 'person', 'New password: %s', '%n new passwords' ),
		'user-gone'  => array( 'people', 'person', 'User deleted: %s', '%n users deleted' ),
		'erased'     => array( 'people', 'person', 'Personal data erased', '' ),
		'setting'    => array( 'settings', 'settings', 'Setting changed: %s', '%n settings changed' ),
		'menu'       => array( 'settings', 'settings', 'Menu saved: %s', '%n menus saved' ),
		'menu-gone'  => array( 'settings', 'settings', 'Menu deleted: %s', '%n menus deleted' ),
		'widgets'    => array( 'settings', 'settings', 'Widgets saved', '' ),
		'customizer' => array( 'settings', 'settings', 'Customizer saved', '' ),
		'divi'       => array( 'settings', 'settings', 'Divi settings saved', '' ),
	);

	/** The filters. */
	const KINDS = array( 'logins' => 'Logins', 'content' => 'Content', 'plugins' => 'Plugins', 'people' => 'People', 'settings' => 'Settings' );

	/** Whose work. */
	const WHO = array( '' => 'Everybody', 'site' => 'Website', 'care' => 'Maintenance' );

	/** When the page could not take all lines of the table: time of the last one it has. @var int */
	public static $more = 0;

	/**
	 * Lines for the page, newest first.
	 *
	 * @param int    $since Only from this time on.
	 * @param string $kind  Filter, may be empty.
	 * @param string $who   Whose work, may be empty.
	 * @param int    $before Only until this time, 0 = now.
	 * @param int    $most  How many lines of the table at most.
	 * @param int    $near  What one person did within these seconds after each other is one line.
	 * @return array Each with time, kind, data.
	 */
	public static function lines( $since, $kind, $who, $before, $most, $near ) {
		self::$more = 0;
		$out  = array();
		$last = array();
		$rows = GuardNgin_Activities::all( $since, self::acts( $kind ), $who, $before, $most );
		self::$more = count( $rows ) < $most ? 0 : end( $rows )['last'];
		foreach ( $rows as $row ) {
			if ( ! isset( self::ACTS[ $row['act'] ] ) ) {
				continue;
			}
			// Several pages, several plugins: one line. Only what has a name, and the same kind of content.
			$group = '' === self::ACTS[ $row['act'] ][3] || ( '' === $row['name'] && $row['n'] > 1 ) ? '' : implode( ' ', array( $row['act'], $row['who'], $row['user'], self::type( $row ), wp_date( 'Y-m-d', $row['last'] ) ) );
			if ( '' !== $group && isset( $last[ $group ] ) && end( $out[ $last[ $group ] ]['data'] )['last'] - $row['last'] <= $near ) {
				$out[ $last[ $group ] ]['data'][] = $row;
				continue;
			}
			if ( '' !== $group ) {
				$last[ $group ] = count( $out );
			}
			$out[] = array( 'time' => $row['last'], 'kind' => self::ACTS[ $row['act'] ][0], 'data' => array( $row ) );
		}
		return $out;
	}

	/**
	 * What belongs to a filter.
	 *
	 * @param string $kind Filter, may be empty.
	 * @return array Empty = everything.
	 */
	public static function acts( $kind ) {
		return '' === $kind ? array() : array_keys( array_filter( self::ACTS, static function ( $is ) use ( $kind ) {
			return $kind === $is[0];
		} ) );
	}

	/**
	 * The words of a line.
	 *
	 * @param array $rows Lines of the table that belong together, newest first.
	 * @return array title, note, flag, rows = those that stand in it: time, text.
	 */
	public static function say( $rows ) {
		$row    = $rows[0];
		$things = array_unique( array_column( $rows, 'thing' ) );
		$flag   = 'care' === $row['who'] ? 'Maintenance' : '';
		$by     = self::by( $row );
		if ( count( $things ) > 1 ) {
			$list = array();
			foreach ( $rows as $one ) {
				$list[] = array( 'time' => $one['last'], 'text' => self::name( $one ) . ( self::more( $one ) ? ', ' . self::more( $one ) : '' ) );
			}
			return array( 'title' => self::many( $row, count( $things ) ), 'note' => $by, 'flag' => $flag, 'rows' => $list );
		}
		$n     = array_sum( array_column( $rows, 'n' ) );
		$first = min( array_column( $rows, 'time' ) );
		$note  = array( self::more( $row ), $by, '' === $row['ip'] ? '' : 'From ' . $row['ip'] . '.' );
		if ( $n > 1 && ! self::is_sum( $row ) ) {
			$note[] = $n . ' times since ' . ( wp_date( 'Y-m-d', $first ) === wp_date( 'Y-m-d', $row['last'] ) ? '' : wp_date( 'j M, ', $first ) ) . wp_date( 'H:i', $first ) . '.';
		}
		$note[0] .= '' === $note[0] ? '' : '.';
		return array( 'title' => self::title( $row ), 'note' => implode( ' ', array_filter( $note ) ), 'flag' => $flag, 'rows' => array() );
	}

	/**
	 * What was done, in a few words.
	 *
	 * @param array $row Line of the table.
	 * @return string
	 */
	public static function title( $row ) {
		if ( ! isset( self::ACTS[ $row['act'] ] ) ) {
			return $row['act'];
		}
		return self::is_sum( $row ) ? self::many( $row, (int) $row['n'] ) : strtr( self::ACTS[ $row['act'] ][2], array( '%s' => self::name( $row ), '%k' => '' === $row['more'] ? 'Content' : $row['more'] ) );
	}

	/**
	 * The same for several.
	 *
	 * @param array $row Line of the table.
	 * @param int   $n   How many.
	 * @return string
	 */
	private static function many( $row, $n ) {
		$type = get_post_type_object( self::type( $row ) );
		return strtr( self::ACTS[ $row['act'] ][3], array( '%n' => (string) $n, '%k' => $type ? ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $type->labels->name, 'UTF-8' ) : strtolower( $type->labels->name ) ) : 'pieces of content' ) );
	}

	/**
	 * Is this one line for a great many?
	 *
	 * @param array $row Line of the table.
	 * @return bool
	 */
	private static function is_sum( $row ) {
		return $row['n'] > 1 && '' === $row['name'] && '' !== self::ACTS[ $row['act'] ][3] && 0 !== strpos( $row['thing'], 'user:' );
	}

	/**
	 * Name of a thing.
	 *
	 * @param array $row Line of the table.
	 * @return string
	 */
	private static function name( $row ) {
		return '' !== $row['name'] ? $row['name'] : ( 0 === strpos( $row['thing'], 'user:' ) ? 'user ' . (int) substr( $row['thing'], 5 ) : 'without a name' );
	}

	/**
	 * What else is known. The kind of content stands in the title already.
	 *
	 * @param array $row Line of the table.
	 * @return string
	 */
	private static function more( $row ) {
		return '' === self::type( $row ) ? $row['more'] : '';
	}

	/**
	 * Who did it.
	 *
	 * @param array $row Line of the table.
	 * @return string
	 */
	private static function by( $row ) {
		$name = '' !== $row['login'] ? $row['login'] : ( $row['user'] ? 'user ' . $row['user'] : '' );
		if ( 'cli' === $row['who'] ) {
			return 'By the command line' . ( '' === $name ? '.' : ' as ' . $name . '.' );
		}
		if ( 'self' === $row['who'] ) { // join 1.7.0
			return 'By GuardNgin.';
		}
		if ( 'login-no' === $row['act'] ) {
			return 'For ' . $name . '.';
		}
		return '' !== $name ? 'By ' . $name . '.' : ( 'wp' === $row['who'] ? 'By WordPress itself.' : 'Nobody was logged in.' );
	}

	/**
	 * Kind of content.
	 *
	 * @param array $row Line of the table.
	 * @return string Empty when it is about something else.
	 */
	private static function type( $row ) {
		return preg_match( '~^post:([^:]+):~', $row['thing'], $m ) ? $m[1] : '';
	}

	/**
	 * Drawing of a line.
	 *
	 * @param array $row Line of the table.
	 * @return string SVG.
	 */
	public static function icon( $row ) {
		return GuardNgin_UI::ic( self::ACTS[ $row['act'] ][1] );
	}

	/**
	 * Last words of the page.
	 *
	 * @return string
	 */
	public static function note() {
		$since = GuardNgin_Activities::since();
		return ! $since ? 'Nothing is written down yet.' : 'Written down since ' . wp_date( 'j M Y', $since ) . '. Each line stays for a year, an internet address for ' . GuardNgin_Activities::ADDRESS . ' days.';
	}
}
