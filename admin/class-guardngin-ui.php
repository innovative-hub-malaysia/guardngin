<?php
/**
 * The look of every page of GuardNgin in wp-admin: the frame (mark, tabs, width), the signs, the small parts. The colours and
 * sizes are in assets/ui.css, all under the class "gn".
 *
 * More pages can come from other code. It says GuardNgin_UI::add() before the hook admin_menu, and gets a place in the menu of
 * GuardNgin, a tab, the frame and the style. Its page only writes what is inside.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/includes/class-guardngin-badge.php';
require_once __DIR__ . '/class-guardngin-help.php'; // lane 153

/**
 * Class GuardNgin_UI
 */
class GuardNgin_UI {

	/** Slug of the menu, and of the page with the dashboard and the history. */
	const MENU = 'guardngin';

	/** The groups and their words. A sign never stands without them. */
	const GROUPS = array( 'now' => 'Needs you now', 'wait' => 'To do', 'fine' => 'Working well' );

	/** The same as one small word, for the state of an area in the table. */
	const STATES = array( 'now' => 'Urgent', 'wait' => 'To do', 'fine' => 'Good' );

	/**
	 * The drawings: first the areas, under the name of their check, then the places of History and the small ones. One line in the
	 * colour of the text, in a field of 24 x 24. A drawing never stands without its word.
	 */
	const ICONS = array(
		'backup'       => 'M4 7c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zM4 7v10c0 1.7 3.6 3 8 3s8-1.3 8-3V7M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3',
		'php'          => 'M8 8l-4 4 4 4M16 8l4 4-4 4M13.5 6l-3 12',
		'cache'        => 'M13 3L5 13.5h6L10 21l9-11h-6.5L13 3z',
		'updates'      => 'M20 11a8 8 0 0 0-14.3-4L4 9M4 4v5h5M4 13a8 8 0 0 0 14.3 4L20 15M20 20v-5h-5',
		'security'     => 'M12 3l7.5 3v5.5c0 4.6-3.1 8-7.5 9.5-4.4-1.5-7.5-4.9-7.5-9.5V6L12 3z',
		'hacked'       => 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM16 16l4.500 4.500',
		'files'        => 'M6 3h8l4 4v14H6V3zM14 3v4h4',
		'speed'        => 'M4.5 17a9 9 0 1 1 15 0M12 14l4-5',
		'pictures'     => 'M4 5h16v14H4V5zM4 16l5-5 4 4 2-2 5 5M15.5 9.5h.01',
		'settings'     => 'M4 7h9M17 7h3M4 17h3M11 17h9M15 5a2 2 0 1 1 0 4 2 2 0 0 1 0-4zM9 15a2 2 0 1 1 0 4 2 2 0 0 1 0-4z',
		'housekeeping' => 'M20.5 3.5l-8.2 8.2M10.2 9.6l4.2 4.2c-.8 2.2-3 4.7-4.6 7.2L3 14.2c2.5-1.6 5-3.8 7.2-4.6zM6.4 17.6l2.7-2.7',
		'email'        => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3 12h18M12 3c2.5 2.5 3.8 5.6 3.8 9s-1.300 6.500-3.800 9c-2.500-2.500-3.800-5.600-3.800-9S9.500 5.500 12 3z',
		'forms'        => 'M5 4h14v12h-7l-4 4v-4H5V4zM9 8.500h6M9 11.500h4',
		'content'      => 'M10 14a4 4 0 0 0 5.700 0l3-3a4 4 0 0 0-5.700-5.700l-1 1M14 10a4 4 0 0 0-5.700 0l-3 3a4 4 0 0 0 5.700 5.700l1-1',
		'errors'       => 'M4 5h16v14H4V5zM7.500 9l3 3-3 3M12.500 15h4',
		'maillog'      => 'M3 6h18v12H3V6zM3 7l9 7 9-7',
		'vault'        => 'M4 4h16v5H4V4zM5.500 9v11h13V9M10 13h4',
		'redirects'    => 'M4.500 19v-4.500a5 5 0 0 1 5-5H20M15.500 5l4.500 4.500-4.500 4.500',
		'law'          => 'M12 4v16M8 20h8M5 7h14M5 7l-2.500 6a2.800 2.800 0 0 0 5 0L5 7zM19 7l-2.500 6a2.800 2.800 0 0 0 5 0L19 7z', // lane law: a pair of scales.
		'overview'     => 'M4 4h6.500v6.500H4V4zM13.500 4H20v6.500h-6.500V4zM4 13.500h6.500V20H4v-6.500zM13.500 13.500H20V20h-6.500v-6.500z',
		'all'          => 'M4 6h16M4 12h16M4 18h16',
		'fixes'        => 'M5 12.500l4.500 4.500L19 7.500',
		'changes'      => 'M9 3v5M15 3v5M6 8h12v3a6 6 0 0 1-12 0V8zM12 17v4',
		'checks'       => 'M12 4a8 8 0 1 0 0 16 8 8 0 0 0 0-16zM12 8v4.500l3 2',
		'person'       => 'M12 4a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM4.5 20c.6-3.4 3.6-5.5 7.5-5.5s6.9 2.1 7.5 5.5',
		'note'         => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 11v5.500M12 7.500h.01',
		'idea'         => 'M9.500 18h5M10.500 21h3M12 3a6 6 0 0 0-3.800 10.600c.8.700 1.300 1.500 1.300 2.400h5c0-.9.500-1.700 1.300-2.400A6 6 0 0 0 12 3z',
		'close'        => 'M6 6l12 12M18 6L6 18',
		'arrow'        => 'M9 5l7 7-7 7',
	);

	/** Two eyes and a smile, in a ring. */
	const FACE = '<svg class="gn-face" width="124" height="124" viewBox="0 0 124 124" fill="none" stroke="currentColor" stroke-width="6" stroke-linecap="round" aria-hidden="true"><path d="M45 46v9M79 46v9M38 74c5 9.500 13.500 15 24 15s19-5.500 24-15"/></svg>';

	/** The name next to it: "Guard" and "Ngin". */
	const NAME = GuardNgin_Badge::NAME; // lane maintenance

	/**
	 * Pages: id => title, cap, show, count, slug, hook, wide, after, in.
	 *
	 * @var array
	 */
	private static $pages = array();

	/**
	 * Add a page.
	 *
	 * @param string $id   Name of the page.
	 * @param array  $page title: name in the menu and in the tab. cap: who may see it. show: function that writes the page.
	 *                     count: function that gives a number for the badge, may be left out. slug: a screen of its own in the
	 *                     menu; without it, it is a tab of the first screen. wide: it needs more room than a text. after: the
	 *                     page that it comes after; without it, it is the last one. in: the page that has it in the menu at its side.
	 *                     Then it is no tab, and the tab of that page is marked. It writes the same menu itself.
	 */
	public static function add( $id, $page ) {
		self::$pages[ $id ] = $page + array( 'count' => null, 'slug' => '', 'hook' => '', 'wide' => false, 'after' => '', 'in' => '' );
		$at                 = array_search( self::$pages[ $id ]['after'], array_keys( self::$pages ), true );
		if ( false !== $at ) {
			self::$pages = array_slice( self::$pages, 0, $at + 1, true ) + array( $id => self::$pages[ $id ] ) + self::$pages;
		}
	}

	/**
	 * The pages that this person may see, in their order.
	 *
	 * @return array
	 */
	public static function pages() {
		return array_filter(
			self::$pages,
			static function ( $page ) {
				return current_user_can( $page['cap'] );
			}
		);
	}

	/**
	 * Address of a page.
	 *
	 * @param string $id Page.
	 * @return string
	 */
	public static function url( $id ) {
		$slug = isset( self::$pages[ $id ] ) ? self::$pages[ $id ]['slug'] : '';
		return admin_url( 'admin.php?page=' . ( $slug ? $slug : self::MENU . '&tab=' . $id ) );
	}

	/** All pages go into the menu under GuardNgin when one has a screen of its own. A tab is there with its address. */
	public static function menu() {
		$more = array_filter( array_column( self::$pages, 'slug' ) );
		if ( ! $more ) {
			return;
		}
		$first = reset( self::$pages );
		add_submenu_page( self::MENU, 'GuardNgin', esc_html( $first['title'] ), $first['cap'], self::MENU );
		add_filter( 'submenu_file', array( __CLASS__, 'marked' ) );
		foreach ( self::$pages as $id => $page ) {
			if ( ! $page['slug'] && $page !== $first ) {
				add_submenu_page( self::MENU, $page['title'], esc_html( $page['title'] ), $page['cap'], self::tab( $id ) );
			} elseif ( $page['slug'] ) {
				self::$pages[ $id ]['hook'] = add_submenu_page(
					self::MENU,
					$page['title'],
					esc_html( $page['title'] ) . self::badge( $page, 'awaiting-mod' ),
					$page['cap'],
					$page['slug'],
					static function () use ( $id, $page ) {
						self::open( $id );
						call_user_func( $page['show'] );
						self::close();
					}
				);
			}
		}
	}

	/**
	 * A tab as the menu of WordPress knows it: an address in place of a name.
	 *
	 * @param string $id Page.
	 * @return string
	 */
	private static function tab( $id ) {
		return 'admin.php?page=' . self::MENU . '&tab=' . $id;
	}

	/**
	 * The line of the menu that is marked. WordPress knows only the screen, not the tab.
	 *
	 * @param string|null $file What WordPress marks.
	 * @return string|null
	 */
	public static function marked( $file ) {
		$is = static function ( $name ) {
			return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_key( $_GET[ $name ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only which line is marked.
		};
		$id = $is( 'tab' );
		return self::MENU === $is( 'page' ) && isset( self::$pages[ $id ] ) && array_keys( self::$pages )[0] !== $id ? self::tab( $id ) : $file;
	}

	/**
	 * Is this one of our screens?
	 *
	 * @param string $hook Name of the screen.
	 * @return bool
	 */
	public static function is_ours( $hook ) {
		return 'toplevel_page_' . self::MENU === $hook || in_array( $hook, array_filter( array_column( self::$pages, 'hook' ) ), true );
	}

	/**
	 * Number behind the name of a page.
	 *
	 * @param array  $page  Page.
	 * @param string $class Class.
	 * @return string HTML, escaped.
	 */
	private static function badge( $page, $class ) {
		$n = $page['count'] ? (int) call_user_func( $page['count'] ) : 0;
		return $n > 0 ? ' <span class="' . esc_attr( $class ) . '">' . esc_html( number_format_i18n( $n ) ) . '</span>' : '';
	}

	/**
	 * Start of a page. WordPress and other plugins put their notices behind the line, so they stay above everything.
	 *
	 * @param string $id Page.
	 */
	public static function open( $id ) {
		echo '<div class="wrap"><hr class="wp-header-end"><div class="gn' . ( empty( self::$pages[ $id ]['wide'] ) ? '' : ' gn-wide' ) . '"><header class="gn-frame"><span class="gn-logo">' . GuardNgin_Badge::mark( 34 ) . '<span class="gn-name">' . self::name() . self::version() . '</span></span><nav class="gn-tabs" aria-label="GuardNgin">'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed drawings.
		$tab = empty( self::$pages[ $id ]['in'] ) ? $id : self::$pages[ $id ]['in'];
		foreach ( self::pages() as $one => $page ) {
			if ( $page['in'] ) {
				continue;
			}
			echo '<a class="gn-tab" href="' . esc_url( self::url( $one ) ) . '"' . ( $one === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $page['title'] ) . self::badge( $page, 'gn-new' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge().
		}
		echo '</nav></header><div id="gn-message" class="gn-toast" role="status" aria-live="polite"></div>';
	}

	/**
	 * The places of a page, as a menu at its left. On a phone they are one line above it. What comes after it stands in a <div>, and
	 * <div class="gn-places"> is around both.
	 *
	 * @param string $label  Name of the menu, for a screen reader.
	 * @param array  $places Each with url, icon (HTML of ic()), name, short = the name on a phone when it is too long there, on = the person is there, count = a number or empty, new = the number is a label
	 *                       that somebody should see, also on a phone.
	 * @return string HTML, escaped.
	 */
	public static function side( $label, $places ) {
		$html = '';
		foreach ( $places as $p ) {
			$html .= '<a href="' . esc_url( $p['url'] ) . '"' . ( $p['on'] ? ' aria-current="page"' : '' ) . '>' . $p['icon'] . '<span' . ( empty( $p['short'] ) ? '>' : ' class="gn-long">' ) . esc_html( $p['name'] ) . '</span>' . ( empty( $p['short'] ) ? '' : '<span class="gn-short">' . esc_html( $p['short'] ) . '</span>' ) . ( '' === $p['count'] ? '' : '<em' . ( empty( $p['new'] ) ? '' : ' class="gn-new"' ) . '>' . esc_html( $p['count'] ) . '</em>' ) . '</a>';
		}
		return '<nav class="gn-side" aria-label="' . esc_attr( $label ) . '">' . $html . '</nav>';
	}

	/** End of a page. Only who may see the page comes to this line, so the way to a person needs no right of its own. */
	public static function close() {
		echo GuardNgin_Help::button() . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in button().
	}

	/**
	 * The mark for the menu, in one colour. WordPress paints it in the colours of the menu.
	 *
	 * @return string Address with the drawing in it.
	 */
	public static function icon() {
		return 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="36 36 168 168"><path fill="#A7AAAD" d="' . implode( '', GuardNgin_Badge::MARK ) . '"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- WordPress wants it like this.
	}

	/**
	 * The name, drawn.
	 *
	 * @return string SVG.
	 */
	private static function name() {
		return '<svg width="112" height="21" viewBox="5 -74 500 94" role="img" aria-label="GuardNgin"><path fill="currentColor" d="' . self::NAME[0] . '"/><path fill="#EA4335" d="' . self::NAME[1] . '"/></svg>';
	}

	/**
	 * lane look156. The version beside the name, so that one look after an update is enough.
	 *
	 * @return string HTML, escaped.
	 */
	private static function version() {
		return '<span class="gn-version"><span class="screen-reader-text">Version </span>' . esc_html( GUARDNGIN_VERSION ) . '</span>';
	}

	/**
	 * The sign for a group. It never stands without its word.
	 *
	 * @param string $state now, wait or fine.
	 * @param int    $size  Pixels.
	 * @return string SVG.
	 */
	public static function sign( $state, $size = 24 ) {
		$signs = array(
			'now'  => '<path fill="var(--gn-urgent)" d="M7.8 1.5h8.4l6.3 6.3v8.4l-6.3 6.3H7.8l-6.3-6.3V7.8z"/><path d="M12 6.5v6.5M12 17.2h.01" stroke="#fff" stroke-width="2.6" stroke-linecap="round"/>',
			'wait' => '<circle cx="12" cy="12" r="5.5" fill="var(--gn-todo)"/>',
			'fine' => '<path d="M5 12.5l4.5 4.5L19 7.5" stroke="' . ( $size > 24 ? 'currentColor' : 'var(--gn-good)' ) . '" stroke-width="' . ( $size > 24 ? '1.6' : '2' ) . '" stroke-linecap="round" stroke-linejoin="round"/>',
		);
		return '<svg width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" aria-hidden="true">' . $signs[ $state ] . '</svg>';
	}

	/**
	 * A drawing out of ICONS.
	 *
	 * @param string $name Name. One that is not in the list gives the lines of "Everything".
	 * @param int    $size Pixels.
	 * @return string SVG.
	 */
	public static function ic( $name, $size = 20 ) {
		return '<svg class="gn-ic" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . self::ICONS[ isset( self::ICONS[ $name ] ) ? $name : 'all' ] . '"/></svg>';
	}

	/**
	 * The state of an area or of a line: its sign and its word.
	 *
	 * @param string $kind good, todo, now, note = good to know, open = nobody has looked. Empty = only the word.
	 * @param string $word Word.
	 * @return string HTML, escaped.
	 */
	public static function state( $kind, $word ) {
		$sign = array(
			'good' => self::sign( 'fine', 17 ),
			'todo' => self::sign( 'wait', 17 ),
			'now'  => self::sign( 'now', 17 ),
			'idea' => self::ic( 'idea', 17 ),
			'note' => self::ic( 'note', 17 ),
			'open' => '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="5.5" stroke="currentColor" stroke-width="2"/></svg>',
		);
		return '<span class="gn-is' . ( isset( $sign[ $kind ] ) ? ' gn-is-' . $kind . '">' . $sign[ $kind ] : '">' ) . '<span>' . esc_html( $word ) . '</span></span>';
	}

	/**
	 * The arrow of a row that opens.
	 *
	 * @param int $size Pixels.
	 * @return string SVG.
	 */
	public static function arrow( $size = 18 ) {
		return '<svg class="gn-arrow" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 5l7 7-7 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}

	/**
	 * A number in a ring: one piece of the ring for each thing. Empty = nothing to do, everything was looked at: the ring is a face that
	 * smiles. '0' = nothing to do, but a check is still to come: a clock.
	 *
	 * @param int|string $n Number.
	 * @return string HTML.
	 */
	public static function ring( $n ) {
		$line = '<circle cx="62" cy="62" r="58"/>';
		if ( $n > 1 && $n <= 24 ) {
			// More pieces than that are only dots. Then it is closed.
			$line = '';
			$gap  = 11;
			for ( $i = 0; $i < $n; $i++ ) {
				$a     = deg2rad( $i * 360 / $n + $gap / 2 - 90 );
				$b     = deg2rad( ( $i + 1 ) * 360 / $n - $gap / 2 - 90 );
				$line .= sprintf( '<path d="M%.2F %.2FA58 58 0 0 1 %.2F %.2F"/>', 62 + 58 * cos( $a ), 62 + 58 * sin( $a ), 62 + 58 * cos( $b ), 62 + 58 * sin( $b ) );
			}
		}
		return '<div class="gn-ring" aria-hidden="true"><svg width="124" height="124" viewBox="0 0 124 124" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round">' . $line . '</svg><span>' . ( $n ? (int) $n : ( '' === $n ? self::FACE : self::ic( 'checks', 56 ) ) ) . '</span></div>';
	}

	/**
	 * A row that opens.
	 *
	 * @param string $key   Name, so that it is still open after the page has news.
	 * @param string $head  What is in the row, before the arrow. HTML, escaped.
	 * @param string $body  What is under it. HTML, escaped.
	 * @param bool   $open  Is it open?
	 * @param string $more  More attributes, escaped.
	 * @return string HTML.
	 */
	public static function fold( $key, $head, $body, $open = false, $more = '' ) {
		return '<details class="gn-fold" data-key="' . esc_attr( $key ) . '"' . $more . ( $open ? ' open' : '' ) . '><summary class="gn-row">' . $head . self::arrow() . '</summary>' . $body . '</details>';
	}

	/**
	 * Sign, title and second line of a row.
	 *
	 * @param string $sign  now, wait, fine, a name out of ICONS, empty = only its place, null = not even that.
	 * @param string $title Title.
	 * @param string $note  Second line.
	 * @param string $more  What is under it, only in a row that does not open. HTML, escaped.
	 * @param string $can   lane 155. Who can solve it, in some words. Empty = nothing is said.
	 * @return string HTML, escaped.
	 */
	public static function who( $sign, $title, $note = '', $more = '', $can = '' ) {
		$tag = $more ? 'div' : 'span';
		if ( $sign && ! isset( self::GROUPS[ $sign ] ) ) {
			return '<span class="gn-pic">' . self::ic( $sign ) . '</span>' . substr( self::who( '', $title, $note, $more, $can ), strlen( '<span class="gn-nosign"></span>' ) );
		}
		return ( $sign ? self::sign( $sign ) : ( null === $sign ? '' : '<span class="gn-nosign"></span>' ) ) . "<$tag class=\"gn-who\"><b>" . ( $sign ? '<span class="screen-reader-text">' . self::GROUPS[ $sign ] . ': </span>' : '' ) . esc_html( $title ) . '</b>' . ( '' === $note ? '' : ' <span>' . esc_html( $note ) . '</span>' ) . ( '' === $can ? '' : ' <span class="gn-can">' . esc_html( $can ) . '</span>' ) . $more . "</$tag>";
	}

	/**
	 * A long list: the first lines, and the others in a row that opens.
	 *
	 * @param array  $rows  Rows, HTML, escaped.
	 * @param string $key   Name of the list.
	 * @param int    $first How many are there at once?
	 * @return string HTML.
	 */
	public static function rows( $rows, $key, $first = 8 ) {
		// Not a row for one single line.
		$first = count( $rows ) <= $first + 1 ? count( $rows ) : $first;
		$more  = array_slice( $rows, $first );
		return implode( '', array_slice( $rows, 0, $first ) ) . ( $more ? self::fold( $key, '<span class="gn-who"><b>' . count( $more ) . ' more</b></span>', '<div class="gn-list gn-rest">' . implode( '', $more ) . '</div>' ) : '' );
	}

	/**
	 * A line of a list with its time.
	 *
	 * @param int    $time  Unix time.
	 * @param string $label One word about it, may be empty.
	 * @param string $title Title.
	 * @param string $note  Second line.
	 * @param string $more  What is at the end, a button for example. HTML, escaped.
	 * @return string HTML.
	 */
	public static function line( $time, $label, $title, $note = '', $more = '' ) {
		return '<div class="gn-row gn-line"><time datetime="' . esc_attr( gmdate( 'c', $time ) ) . '">' . esc_html( self::date( $time ) ) . '</time><div class="gn-who"><b>' . esc_html( $title ) . ( '' === $label ? '' : ' <span class="gn-new">' . esc_html( $label ) . '</span>' ) . '</b>' . ( '' === $note ? '' : '<span>' . esc_html( $note ) . '</span>' ) . '</div>' . $more . '</div>';
	}

	/**
	 * Names and values as data-... of a button.
	 *
	 * @param array $data Names without "data-" => values.
	 * @return string HTML, escaped, with a space before it.
	 */
	public static function data( $data ) {
		$html = '';
		foreach ( $data as $name => $value ) {
			$html .= ' data-' . $name . '="' . esc_attr( $value ) . '"';
		}
		return $html;
	}

	/**
	 * Date and time, short.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	public static function date( $time ) {
		return wp_date( 'j M Y, H:i', $time );
	}
}
