<?php
/**
 * The button that closes comments under posts, pages and files that are here already, with Undo. Comments that are there stay. Only a person presses it:
 * a blog can want comments. See GuardNgin_Comments::old() for the point.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Comments_Close
 */
class GuardNgin_Comments_Close {

	const FIX = 'comments-close';

	/** So many with one click. */
	const MOST = 2000;

	/**
	 * The button. No page is tested after it: the form below a post goes, and nothing else can change.
	 *
	 * @param callable $note GuardNgin_Fixes::note(): keeps old and new before the change.
	 * @return array For GuardNgin_Fixes.
	 */
	public static function close( $note ) {
		$ids = GuardNgin_Comments::open( self::MOST );
		if ( ! $ids ) {
			return array( 'ok' => true, 'message' => 'Nothing here accepts comments any more.', 'none' => true );
		}
		if ( ! $note( array(), array( 'posts' => $ids ) ) ) {
			return array( 'ok' => false, 'message' => 'The database did not keep the note for Undo. Nothing was changed.', 'later' => true );
		}
		return self::closed( $ids );
	}

	/**
	 * Close them, and look whether it is so.
	 *
	 * @param array $ids Numbers of posts.
	 * @return array For GuardNgin_Fixes.
	 */
	private static function closed( $ids ) {
		if ( self::set( $ids, 'open', 'closed' ) ) {
			self::set( $ids, 'closed', 'open' );
			return array( 'ok' => false, 'message' => 'The database did not save the change. Everything is as before.', 'later' => true );
		}
		$more = count( $ids ) >= self::MOST ? ' There can be more: look at the next check.' : '';
		return array( 'ok' => true, 'message' => 'Comments are closed under posts, pages and files that were here: ' . count( $ids ) . '. Comments that are there stay.' . $more, 'old' => array(), 'new' => array( 'posts' => $ids ) );
	}

	/**
	 * Write it, only where it is as we think. Not with wp_update_post(): that would make a new version and a new date of every post.
	 *
	 * @param array  $ids  Numbers of posts.
	 * @param string $from Value now.
	 * @param string $to   New value.
	 * @return int How many still have the value of before. -1 = the database did not answer.
	 */
	private static function set( $ids, $from, $to ) {
		global $wpdb;
		$left = 0;
		foreach ( array_chunk( array_map( 'intval', $ids ), 500 ) as $part ) {
			$in = implode( ',', $part );
			$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->posts SET comment_status = %s WHERE comment_status = %s AND ID IN ($in)", $to, $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- only numbers.
			$n = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE comment_status = %s AND ID IN ($in)", $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- only numbers.
			array_map( 'clean_post_cache', $part );
			if ( ! is_numeric( $n ) || $wpdb->last_error ) {
				return -1;
			}
			$left += (int) $n;
		}
		GuardNgin_Output::fresh();
		return $left;
	}

	/**
	 * PHP was stopped after the note.
	 *
	 * @param array $old  Nothing.
	 * @param array $new  posts.
	 * @param bool  $back Only back.
	 * @return array For GuardNgin_Fixes.
	 */
	public static function finish( $old, $new, $back ) {
		if ( $back ) {
			self::set( $new['posts'], 'closed', 'open' );
			return array( 'ok' => false, 'message' => 'The change stopped every time, so comments are open there again.', 'later' => true );
		}
		return self::closed( $new['posts'] );
	}

	/**
	 * Undo. What was deleted since stays so.
	 *
	 * @param array $line Line of the log.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		$ids = isset( $line['new']['posts'] ) ? (array) $line['new']['posts'] : array();
		return ! $ids || self::set( $ids, 'closed', 'open' )
			? array( 'ok' => false, 'message' => 'The database did not save the change. Try it again.' )
			: array( 'ok' => true, 'message' => 'Comments are open again where they were: ' . count( $ids ) . '.' );
	}
}
