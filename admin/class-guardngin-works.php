<?php
/**
 * A deletion that is at work, on the screen: in History, on the Dashboard and in its point. lane clean-progress.
 *
 * The page asks for it every 10 seconds, see works() in admin.js. So each place has the key of the job and what it shows at this moment.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once GUARDNGIN_DIR . 'includes/class-guardngin-fix-log.php';

/**
 * Class GuardNgin_Works
 */
class GuardNgin_Works {

	/**
	 * For the element that shows a job.
	 *
	 * @param string $key Key of the job.
	 * @param array  $x   See GuardNgin_Clean_Now::all().
	 * @return string Attributes, escaped.
	 */
	public static function data( $key, $x ) {
		$line = self::line( $key );
		return GuardNgin_UI::data( array( 'works' => $key . ':' . $x['is'] . (int) $x['undo'] . ':' . ( $line ? $line['key'] : '' ) ) );
	}

	/**
	 * The word beside the title. It turns only while something is at work.
	 *
	 * @param array $x See GuardNgin_Clean_Now::all().
	 * @return string HTML, escaped.
	 */
	public static function flag( $x ) {
		return '&ensp;<span class="gn-new gn-works">' . ( 'run' === $x['is'] ? '<i class="gn-turn" aria-hidden="true"></i>' : '' ) . esc_html( GuardNgin_Clean_Now::word( $x['is'] ) ) . '</span>';
	}

	/**
	 * Where it is.
	 *
	 * @param array  $x    See GuardNgin_Clean_Now::all().
	 * @param string $more What stands behind it.
	 * @return string HTML, escaped.
	 */
	public static function say( $x, $more = '' ) {
		return '<span><span class="gn-step">' . esc_html( $x['say'] ) . '</span>' . ( 'run' === $x['is'] ? ' You can close this page.' : '' ) . esc_html( $more ) . '</span>';
	}

	/**
	 * The card on the Dashboard.
	 *
	 * @return string HTML, escaped. Empty = nothing is at work.
	 */
	public static function card() {
		$rows = '';
		foreach ( GuardNgin_Clean_Now::all() as $key => $x ) {
			$rows .= '<div class="gn-row"' . self::data( $key, $x ) . '><span class="gn-pic">' . GuardNgin_UI::ic( 'checks' ) . '</span><span class="gn-who"><b>' . esc_html( $x['title'] ) . self::flag( $x ) . '</b> ' . self::say( $x ) . '</span></div>';
		}
		return '' === $rows ? '' : '<div class="gn-card gn-list gn-now-works">' . $rows . '</div>';
	}

	/**
	 * The same in the point of an area.
	 *
	 * @param string $id Point.
	 * @return string HTML, escaped. Empty = nothing of it is at work.
	 */
	public static function point( $id ) {
		foreach ( GuardNgin_Clean_Now::all() as $key => $x ) {
			$ids = array( GuardNgin_Goes::ID . $x['slug'], GuardNgin_Clean_Look::ID . $x['slug'], GuardNgin_Clean_Moved::ID . $x['slug'] );
			if ( in_array( $id, $ids, true ) || ( 'house-managewp' === $id && GuardNgin_Clean_List::WORKER === $x['slug'] ) ) {
				return '<p' . self::data( $key, $x ) . '><span class="gn-step">' . esc_html( $x['say'] ) . '</span>' . self::flag( $x ) . '</p>';
			}
		}
		return '';
	}

	/**
	 * News for an open page.
	 *
	 * @param string $shown What the page shows, as in data(), with "," between them.
	 * @param bool   $board Is it the Dashboard? Then all of it comes anew when something is different.
	 * @return array say: key => where it is. rows: key => its new line. end: what came to its end, for the message. board: it needs a new one.
	 */
	public static function news( $shown, $board ) {
		$all = GuardNgin_Clean_Now::all();
		$out = array( 'say' => array(), 'rows' => array(), 'end' => array(), 'board' => false );
		$was = array();
		foreach ( explode( ',', $shown ) as $one ) {
			if ( preg_match( '~^(c[0-9a-f]{7}):([a-z]+[01]):([\w-]*)$~', $one, $m ) ) {
				$was[ $m[1] ] = array( $m[2], $m[3] );
			}
		}
		foreach ( $was as $key => list( $is, $id ) ) {
			if ( isset( $all[ $key ] ) && $is === $all[ $key ]['is'] . (int) $all[ $key ]['undo'] ) {
				$out['say'][ $key ] = $all[ $key ]['say'];
				continue;
			}
			$out['board'] = $board;
			$line         = self::line( $key, $id );
			if ( ! isset( $all[ $key ] ) && $line ) {
				$out['end'][] = self::end( $line, 0 === strpos( $is, 'wait' ) );
			}
			if ( ! $board ) {
				require_once __DIR__ . '/class-guardngin-history.php';
				$out['rows'][ $key ] = $line ? GuardNgin_History::one( $line ) : '';
			}
		}
		$out['board'] = $out['board'] || ( $board && array_diff_key( $all, $was ) );
		return $out;
	}

	/**
	 * Undo of a deletion was pressed in History: its line says at once that it is at work.
	 *
	 * @param string $id    Key of the line.
	 * @param string $place Place on the Dashboard. Empty = History.
	 * @return array row. Empty = it is another fix.
	 */
	public static function undone( $id, $place ) {
		$line = '' === $place ? self::line( '', $id ) : null;
		if ( ! $line || '' === GuardNgin_Clean_List::slug( $line['fix'] ) ) {
			return array();
		}
		require_once __DIR__ . '/class-guardngin-history.php';
		return array( 'row' => GuardNgin_History::one( $line ) );
	}

	/**
	 * The line of History that belongs to a job.
	 *
	 * @param string $key Key of the job.
	 * @param string $id  Key of the line, when the page knows it: a job that did not work is not in its line any more.
	 * @return array|null
	 */
	private static function line( $key, $id = '' ) {
		foreach ( array_reverse( GuardNgin_Fix_Log::log() ) as $line ) {
			if ( '' === $id ? isset( $line['new']['job'] ) && $key === (string) $line['new']['job'] : $id === $line['key'] ) {
				return $line;
			}
		}
		return null;
	}

	/**
	 * How it ended, in one sentence.
	 *
	 * @param array $line Line.
	 * @param bool  $wait Did it only wait for its turn? Then it was never away.
	 * @return string
	 */
	private static function end( $line, $wait ) {
		$name = GuardNgin_Clean_List::one( GuardNgin_Clean_List::slug( $line['fix'] ) )['name'];
		return $line['undone'] ? $name . ( $wait ? ' stays.' : ' is back.' ) : GuardNgin_Words::plain( preg_replace( '~^(.{8,110}?\.)\s.*$~s', '$1', $line['message'] ) );
	}
}
