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

/**
 * Class GuardNgin_UI
 */
class GuardNgin_UI {

	/** Slug of the menu, and of the page with the dashboard and the history. */
	const MENU = 'guardngin';

	/** The groups and their words. A sign never stands without them. */
	const GROUPS = array( 'now' => 'Needs you now', 'wait' => 'To do', 'fine' => 'Working well' );

	/** The name next to it: "Guard" and "Ngin". */
	const NAME = array( 'M30.8 1.4Q23.6 1.4 17.8 -1.9Q11.9 -5.1 8.4 -11.4Q5 -17.6 5 -26.6V-43.4Q5 -56.9 12.6 -64.2Q20.2 -71.4 33.2 -71.4Q46.1 -71.4 53.2 -64.6Q60.2 -57.7 60.2 -46V-45.6H47.2V-46.4Q47.2 -52 43.8 -55.8Q40.3 -59.6 33.2 -59.6Q26.2 -59.6 22.2 -55.3Q18.2 -51 18.2 -43.6V-26.4Q18.2 -19.1 22.2 -14.7Q26.2 -10.2 33.4 -10.2Q40.6 -10.2 43.9 -14Q47.2 -17.8 47.2 -23.6V-24.6H30.6V-35.8H60.2V0H48V-6.7H46.2Q45.5 -5 44 -3.1Q42.4 -1.2 39.3 0.1Q36.2 1.4 30.8 1.4ZM90.1 0.8Q84.3 0.8 80 -1.9Q75.6 -4.5 73.2 -9.2Q70.8 -13.9 70.8 -20V-49.6H83.4V-21Q83.4 -15.4 86.2 -12.6Q88.9 -9.8 94 -9.8Q99.8 -9.8 103 -13.7Q106.2 -17.5 106.2 -24.4V-49.6H118.8V0H106.4V-6.5H104.6Q103.4 -4 100.1 -1.6Q96.8 0.8 90.1 0.8ZM146.2 1.4Q140.9 1.4 136.7 -0.5Q132.5 -2.3 130.1 -5.9Q127.6 -9.4 127.6 -14.5Q127.6 -22.2 133 -26.1Q138.4 -30 146.8 -30H160.4V-32.8Q160.4 -36.3 158.2 -38.6Q156 -40.8 151.2 -40.8Q146.5 -40.8 144.2 -38.7Q141.9 -36.5 141.2 -33.1L129.6 -37Q130.8 -40.8 133.5 -44Q136.1 -47.1 140.6 -49Q145 -51 151.4 -51Q161.2 -51 166.9 -46.1Q172.6 -41.2 172.6 -31.9V-13.4Q172.6 -10.4 175.4 -10.4H179.4V0H171Q167.3 0 164.9 -1.8Q162.5 -3.6 162.5 -6.6V-6.7H160.6Q160.2 -5.5 158.8 -3.5Q157.4 -1.6 154.4 -0.1Q151.4 1.4 146.2 1.4ZM148.4 -8.8Q153.7 -8.8 157.1 -11.8Q160.4 -14.7 160.4 -19.6V-20.6H147.7Q144.2 -20.6 142.2 -19.1Q140.2 -17.6 140.2 -14.9Q140.2 -12.2 142.3 -10.5Q144.4 -8.8 148.4 -8.8ZM186.6 0V-49.6H199V-44H200.8Q201.9 -47 204.5 -48.4Q207 -49.8 210.4 -49.8H216.4V-38.6H210.2Q205.4 -38.6 202.3 -36Q199.2 -33.5 199.2 -28.2V0ZM244.2 1.4Q238.3 1.4 233.2 -1.5Q228 -4.5 224.9 -10.2Q221.8 -15.9 221.8 -24V-25.6Q221.8 -33.7 224.9 -39.4Q228 -45.1 233.1 -48Q238.2 -51 244.2 -51Q251 -51 254.5 -48.8Q258 -46.5 259.6 -43.9H261.4V-70H274V0H261.6V-6H259.8Q258.1 -3.2 254.6 -0.9Q251 1.4 244.2 1.4ZM248 -9.6Q253.8 -9.6 257.7 -13.4Q261.6 -17.1 261.6 -24.3V-25.3Q261.6 -32.5 257.8 -36.2Q253.9 -40 248 -40Q242.2 -40 238.3 -36.2Q234.4 -32.5 234.4 -25.3V-24.3Q234.4 -17.1 238.3 -13.4Q242.2 -9.6 248 -9.6Z', 'M288.1 0V-70H313.9L322.1 -6.6H323.9V-70H337.1V0H311.3L303.1 -63.4H301.3V0ZM352.9 20V8H378.7Q381.4 8 381.4 5V-7.2H379.6Q378.1 -3.9 374.6 -1.2Q371.2 1.4 364.1 1.4Q358 1.4 353.1 -1.5Q348.2 -4.5 345.3 -10.2Q342.4 -15.8 342.4 -23.9V-25.7Q342.4 -33.7 345.4 -39.4Q348.5 -45 353.5 -48Q358.6 -51 364.6 -51Q370.6 -51 374.1 -48.8Q377.7 -46.5 379.6 -42.4H381.4V-49.6H394V12.2Q394 15.6 391.9 17.8Q389.7 20 386.3 20ZM368.2 -10.6Q374.1 -10.6 377.8 -14.4Q381.4 -18.1 381.4 -24.2V-25.4Q381.4 -31.5 377.8 -35.2Q374.1 -39 368.2 -39Q362.4 -39 358.7 -35.3Q355 -31.6 355 -25.4V-24.2Q355 -18 358.7 -14.3Q362.4 -10.6 368.2 -10.6ZM426.1 -54.8Q422.2 -54.8 419.4 -57.6Q416.6 -60.3 416.6 -64.3Q416.6 -68.3 419.4 -71Q422.2 -73.8 426.1 -73.8Q430 -73.8 432.8 -71Q435.6 -68.3 435.6 -64.3Q435.6 -60.3 432.8 -57.6Q430 -54.8 426.1 -54.8ZM403.1 0V-12H419.9V-37.6H404.3V-49.6H432.5V-12H446.9V0ZM458.4 0V-49.6H471V-42.2H472.8Q474.5 -46.4 478.3 -48.7Q482.1 -51 487.2 -51Q492 -51 495.9 -49Q499.9 -46.9 502.2 -42.6Q504.6 -38.2 504.6 -31.4V0H492V-28.2Q492 -33.5 489.4 -36.5Q486.9 -39.6 482.1 -39.6Q476.6 -39.6 473.8 -35.9Q471 -32.1 471 -25.8V0Z' );

	/**
	 * Pages: id => title, cap, show, count, slug, hook.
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
	 *                     menu; without it, it is a tab of the first screen.
	 */
	public static function add( $id, $page ) {
		self::$pages[ $id ] = $page + array( 'count' => null, 'slug' => '', 'hook' => '' );
	}

	/**
	 * The pages that this person may see, in the order in which they came.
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

	/** Pages with a screen of their own go into the menu under GuardNgin. The first screen is there with its own name then. */
	public static function menu() {
		$more = array_filter( array_column( self::$pages, 'slug' ) );
		if ( ! $more ) {
			return;
		}
		$first = reset( self::$pages );
		add_submenu_page( self::MENU, 'GuardNgin', esc_html( $first['title'] ), $first['cap'], self::MENU );
		foreach ( self::$pages as $id => $page ) {
			if ( $page['slug'] ) {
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
		echo '<div class="wrap"><hr class="wp-header-end"><div class="gn"><header class="gn-frame"><span class="gn-logo">' . GuardNgin_Badge::mark( 34 ) . self::name() . '</span><nav class="gn-tabs" aria-label="GuardNgin">'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed drawings.
		foreach ( self::pages() as $one => $page ) {
			echo '<a class="gn-tab" href="' . esc_url( self::url( $one ) ) . '"' . ( $one === $id ? ' aria-current="page"' : '' ) . '>' . esc_html( $page['title'] ) . self::badge( $page, 'gn-new' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge().
		}
		echo '</nav></header><div id="gn-message" class="gn-toast" role="status" aria-live="polite"></div>';
	}

	/** End of a page. */
	public static function close() {
		echo '</div></div>';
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
	 * The arrow of a row that opens.
	 *
	 * @param int $size Pixels.
	 * @return string SVG.
	 */
	public static function arrow( $size = 18 ) {
		return '<svg class="gn-arrow" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 5l7 7-7 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}

	/**
	 * A number in a ring: one piece of the ring for each thing. Empty = a closed ring with a check mark. '0' = nothing to do, but
	 * not everything could be checked: no check mark.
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
		return '<div class="gn-ring" aria-hidden="true"><svg width="124" height="124" viewBox="0 0 124 124" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round">' . $line . '</svg><span>' . ( '' === $n ? self::sign( 'fine', 56 ) : (int) $n ) . '</span></div>';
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
	 * @param string $sign  now, wait, fine, empty = only its place, null = not even that.
	 * @param string $title Title.
	 * @param string $note  Second line.
	 * @param string $more  What is under it, only in a row that does not open. HTML, escaped.
	 * @return string HTML, escaped.
	 */
	public static function who( $sign, $title, $note = '', $more = '' ) {
		$tag = $more ? 'div' : 'span';
		return ( $sign ? self::sign( $sign ) : ( null === $sign ? '' : '<span class="gn-nosign"></span>' ) ) . "<$tag class=\"gn-who\"><b>" . ( $sign ? '<span class="screen-reader-text">' . self::GROUPS[ $sign ] . ': </span>' : '' ) . esc_html( $title ) . '</b>' . ( '' === $note ? '' : ' <span>' . esc_html( $note ) . '</span>' ) . $more . "</$tag>";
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
	 * Date and time, short.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	public static function date( $time ) {
		return wp_date( 'j M Y, H:i', $time );
	}
}
