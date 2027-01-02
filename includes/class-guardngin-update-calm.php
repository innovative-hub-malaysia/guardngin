<?php
/**
 * Does somebody use the website at this moment? Then the updates of the night wait some minutes.
 *
 * While an update is open, everybody sees the page for updates, and what a person sends in these seconds is not saved. So GuardNgin looks
 * before: a page that is being edited, somebody at work in wp-admin, an enquiry, an order or an email of the last minutes. A person who presses a
 * button has decided it, and is at work in wp-admin: then nobody waits.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Update_Calm
 */
class GuardNgin_Update_Calm {

	/** Option: when the night waited the last time, and why. */
	const WAIT = 'guardngin_update_wait';

	/** The night tries again after these seconds. */
	const AGAIN = 5 * MINUTE_IN_SECONDS;

	/** An open editor writes its mark at least every two minutes, also in a window behind others. It stops when nobody has touched it for an hour. */
	const LOCK = 5 * MINUTE_IN_SECONDS;

	/** Somebody was at work in wp-admin. */
	const WORK = 15 * MINUTE_IN_SECONDS;

	/** An enquiry or an order came: the same person can send another one, or go back to a page of it. */
	const CAME = 5 * MINUTE_IN_SECONDS;

	/** Tables with enquiries and orders: name => column with the time, is it UTC? */
	const TABLES = array(
		GuardNgin_Vault_Link::TABLE => array( 'submitted_at', true ), // join 1.7.0: only that class knows Form Vault.
		'db7_forms'       => array( 'form_date', false ),
		'e_submissions'   => array( 'created_at_gmt', true ),
		'gf_entry'        => array( 'date_created', true ),
		'wpforms_entries' => array( 'date', true ),
		'wc_orders'       => array( 'date_created_gmt', true ),
	);

	/** The same in the table of the pages. */
	const POSTS = array( 'flamingo_inbound', 'divi_cf_db', 'shop_order', 'edd_payment' );

	/**
	 * Why should an update wait?
	 *
	 * @return string Whole sentence without a full stop. Empty = nobody is there, as far as GuardNgin can see.
	 */
	public static function why() {
		global $wpdb;
		$now = time();
		// join 1.7.0: somebody works on the website behind this page. An update would close it for this person too.
		if ( GuardNgin_Maintenance::until( GuardNgin_Lock::fresh( GuardNgin_Maintenance::SWITCH ) ) ) {
			return 'the maintenance page was on';
		}
		// It would pack half of the old plugin and half of the new one, and a way back would put its own notes back too. A dead one does not hold the night up.
		if ( GuardNgin_Backup_New::is_running( 2 * HOUR_IN_SECONDS ) ) {
			return 'UpdraftPlus was making a backup';
		}
		if ( GuardNgin_Breaks::is_lately() ) { // join holes: nobody could say whether the update was the reason.
			return 'the website broke off by itself';
		}
		// Written every five minutes at most, so it can be that much older than the last click.
		if ( self::within( (int) GuardNgin_Lock::fresh( GuardNgin_Way_Home::ACTIVE, 0 ), self::WORK + GuardNgin_Way_Home::MARK, $now ) ) {
			return 'somebody was at work in wp-admin';
		}
		$quiet = $wpdb->suppress_errors( true );
		try {
			$lock = $wpdb->get_var( "SELECT MAX( CAST( SUBSTRING_INDEX( meta_value, ':', 1 ) AS UNSIGNED ) ) FROM {$wpdb->postmeta} WHERE meta_key = '_edit_lock'" ); // phpcs:ignore WordPress.DB
			if ( $wpdb->last_error ) {
				return 'the database did not say whether somebody edits a page';
			}
			if ( self::within( (int) $lock, self::LOCK, $now ) ) {
				return 'somebody edited a page';
			}
			if ( self::came() ) {
				return 'an enquiry or an order came in';
			}
			return self::sent( $now ) ? 'the website sent an email, and that can be an enquiry' : '';
		} finally {
			$wpdb->suppress_errors( $quiet );
		}
	}

	/**
	 * Was this a moment ago? A clock that is a little fast counts too, a time far in the future does not.
	 *
	 * @param int $time    Time.
	 * @param int $seconds How long it counts.
	 * @param int $now     Now.
	 * @return bool
	 */
	public static function within( $time, $seconds, $now ) {
		return $time > $now - $seconds && $time < $now + $seconds;
	}

	/**
	 * Did an enquiry or an order come in the last minutes?
	 *
	 * @return bool
	 */
	private static function came() {
		global $wpdb;
		$from = array(
			'utc'  => gmdate( 'Y-m-d H:i:s', time() - self::CAME ),
			'here' => wp_date( 'Y-m-d H:i:s', time() - self::CAME ),
		);
		$here = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
		foreach ( self::TABLES as $name => list( $column, $utc ) ) {
			$name = $wpdb->prefix . $name;
			if ( in_array( $name, $here, true ) && $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM `$name` WHERE `$column` >= %s LIMIT 1", $from[ $utc ? 'utc' : 'here' ] ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL -- own list.
				return true;
			}
		}
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->posts} WHERE post_type IN ( '" . implode( "', '", self::POSTS ) . "' ) AND post_date >= %s LIMIT 1", $from['here'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- own list.
	}

	/**
	 * Did an email go out in the last minutes, or was one tried? Many forms save nothing: then the email is the only sign of an enquiry.
	 * Nobody knows here what is in it, so every email counts, but not the ones of GuardNgin and its tests: only they have a subject.
	 *
	 * @param int $now Now.
	 * @return bool
	 */
	private static function sent( $now ) {
		foreach ( array_reverse( (array) GuardNgin_Lock::fresh( GuardNgin_Maillog::OPTION, array() ) ) as $x ) {
			if ( ! isset( $x['time'] ) || $x['time'] <= $now - self::CAME ) {
				return false; // The newest is the last one.
			}
			if ( empty( $x['subject'] ) && self::within( (int) $x['time'], self::CAME, $now ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Has the night to wait now? It is written down, so that the points can say it.
	 *
	 * @return bool
	 */
	public static function waits() {
		$why = self::why();
		if ( '' !== $why ) {
			update_option( self::WAIT, array( 'time' => time(), 'why' => $why ), false );
		} elseif ( get_option( self::WAIT ) ) {
			delete_option( self::WAIT );
		}
		return '' !== $why;
	}

	/**
	 * Did the last night end before an update could begin?
	 *
	 * @return string Sentence with a space before it. Empty = no.
	 */
	public static function said() {
		$x = get_option( self::WAIT );
		return is_array( $x ) && isset( $x['time'], $x['why'] ) && $x['time'] > time() - DAY_IN_SECONDS ? ' At ' . wp_date( 'H:i', $x['time'] ) . ' GuardNgin waited, because ' . $x['why'] . '. It tries again every few minutes, and else in the next night.' : '';
	}
}
