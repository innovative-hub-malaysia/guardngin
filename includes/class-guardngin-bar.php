<?php
/**
 * The speech bubble with a number in the black bar at the top ("Comments"). Where comments are off and nobody has ever needed them, it
 * is one thing less to wonder about. Only this entry goes. The menu "Comments" at the left stays, and nothing in WordPress is changed:
 * without GuardNgin the bubble is there again.
 *
 * A check decides and saves its answer, so a page asks the database nothing. What can be seen without a question, the setting for new
 * posts, is read in every page: opens somebody comments, the bubble is back at once.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Bar
 */
class GuardNgin_Bar {

	/** Option: "quiet" = nobody needs the bubble, everything else = it stays. Also the name of the timer that saves it after an update. */
	const COMMENTS = 'guardngin_bar';

	/** Hooks. */
	public static function init() {
		// WordPress puts it in at 60.
		add_action( 'admin_bar_menu', GuardNgin_Quiet::hook( array( __CLASS__, 'show' ) ), 99 );
		add_action( self::COMMENTS, array( __CLASS__, 'timer' ) );
	}

	/**
	 * The bar is made, in wp-admin or on the website.
	 *
	 * @param WP_Admin_Bar $bar The bar.
	 */
	public static function show( $bar ) {
		$all = wp_load_alloptions();
		if ( isset( $all[ self::COMMENTS ] ) && 'quiet' === $all[ self::COMMENTS ] && 'open' !== get_option( 'default_comment_status' ) ) {
			$bar->remove_node( 'comments' );
		}
	}

	/** Save the answer soon, in a request of its own. After an update nobody waits for the next check. */
	public static function plan() {
		wp_next_scheduled( self::COMMENTS ) || wp_schedule_single_event( time(), self::COMMENTS );
	}

	/** The timer of plan(). */
	public static function timer() {
		guardngin_load_checks();
		self::save();
	}

	/** Save the answer. */
	public static function save() {
		if ( ! GuardNgin_Runner::readonly() ) {
			update_option( self::COMMENTS, self::needed() ? 'needed' : 'quiet', true );
		}
	}

	/**
	 * Does somebody need the bubble? The setting for new posts is not in the answer, see show().
	 *
	 * @return bool Also yes when the database did not answer.
	 */
	private static function needed() {
		global $wpdb;
		if ( GuardNgin_Comments::reviews() ) {
			return true;
		}
		$n = GuardNgin_Comments::count();
		if ( null === $n || $n['used'] || $n['waiting'] ) {
			return true;
		}
		// Reviews that wait in a shop that has switched them off: they are not in count(), and the bubble counts them.
		$wait = $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->comments WHERE comment_approved = '0' AND comment_type IN ('','comment','review')" );
		if ( ! is_numeric( $wait ) || $wait || $wpdb->last_error ) {
			return true;
		}
		// An entry of a menu, for example, can have "open" from an old version, and nobody can write a comment there.
		$types = array_map( 'esc_sql', get_post_types_by_support( 'comments' ) );
		if ( ! $types ) {
			return false;
		}
		$open = $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE comment_status = 'open' AND post_status = 'publish' AND post_type IN ('" . implode( "','", $types ) . "')" ); // phpcs:ignore WordPress.DB.PreparedSQL -- escaped above.
		return ! is_numeric( $open ) || $open || $wpdb->last_error;
	}
}
