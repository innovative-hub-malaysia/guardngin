<?php
/**
 * Comments and pingbacks for new posts. A website where no reader has ever written a comment does not need them, so they are
 * switched off by themselves. Where readers write, a person decides. Pingbacks are no comments of readers: they always go.
 *
 * Comments that are there stay. The posts that accept some today stay as they are until a person presses the button for them.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Comments
 */
class GuardNgin_Comments {

	/** Lane less-notices: what the point and the button mean. Products are not in it: their comments are reviews. */
	const OPEN = "comment_status = 'open' AND post_status IN ('publish','inherit') AND post_type IN ('post','page','attachment','project')";

	/** The comment that WordPress itself writes under the first post. */
	const SAMPLE = 'wapuu@wordpress.example';

	/**
	 * How many comments do people have here? Also reviews and lessons of other plugins, with a type and a state of their own. Only
	 * what a program or the team writes is left out. A type that nobody knows counts: then nothing is changed. Reviews of products
	 * in a shop are not in it, see reviews().
	 *
	 * @return array|null used, waiting. Null = the database did not answer.
	 */
	public static function count() {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(CASE WHEN c.comment_approved NOT IN ('0','spam','trash','post-trashed') THEN 1 END) AS used, COUNT(CASE WHEN c.comment_approved = '0' THEN 1 END) AS waiting FROM $wpdb->comments c LEFT JOIN $wpdb->posts p ON p.ID = c.comment_post_ID WHERE c.comment_type NOT IN ('pingback','trackback','note','editorial-comment','webhook_delivery') AND RIGHT(c.comment_type, 5) <> '_note' AND RIGHT(c.comment_type, 4) <> '_log' AND c.comment_author_email <> %s AND NOT ( COALESCE(p.post_type, '') = 'product' AND c.comment_type IN ('','comment','review') )", self::SAMPLE ), ARRAY_A );
		return isset( $row['used'], $row['waiting'] ) && ! $wpdb->last_error ? array_map( 'intval', $row ) : null;
	}

	/**
	 * Why do comments stay on, when nobody has clicked?
	 *
	 * @param array|null $n See count().
	 * @return string Part of a sentence. Empty = nobody uses them.
	 */
	private static function why( $n ) {
		if ( null === $n ) {
			return 'GuardNgin could not read whether people use them here';
		}
		if ( $n['used'] ) {
			return 'people use them here. Comments, reviews and lessons: ' . $n['used'];
		}
		return self::reviews() ? 'this shop has reviews, and a new product would start without them' : '';
	}

	/**
	 * Is this a shop with reviews? A new product takes the setting for comments, so it would start without reviews.
	 *
	 * @return bool
	 */
	public static function reviews() {
		return ( class_exists( 'WooCommerce', false ) || GuardNgin_Tools::active( 'woocommerce/woocommerce.php' ) ) && 'no' !== get_option( 'woocommerce_enable_reviews', 'yes' );
	}

	/**
	 * What is on for new posts?
	 *
	 * @return array Words.
	 */
	private static function on() {
		return array_keys(
			array_filter(
				array(
					'pingbacks out' => (bool) get_option( 'default_pingback_flag' ),
					'pingbacks in'  => 'open' === get_option( 'default_ping_status' ),
					'comments'      => self::accept(),
				)
			)
		);
	}

	/**
	 * Do new posts accept comments?
	 *
	 * @return bool
	 */
	private static function accept() {
		return 'open' === get_option( 'default_comment_status' );
	}

	/**
	 * The point.
	 *
	 * @return array Item.
	 */
	public static function point() {
		$t  = 'GuardNgin_Tools';
		$on = self::on();
		if ( ! $on ) {
			return $t::item( 'settings-comments', 'ok', 'Comments and pingbacks are off for new posts' );
		}
		$title = 'On for new posts: ' . implode( ', ', $on );
		$only  = 'Only for new posts: pages that exist do not change. ';
		if ( ! self::accept() ) {
			return $t::item( 'settings-comments', 'fix', $title, $only . 'Comments are off already.', 'comments-off' );
		}
		$n = self::count();
		if ( null === $n ) {
			return $t::item( 'settings-comments', 'info', $title, 'GuardNgin could not read whether people write comments here, so nothing is changed.' ) + array( 'unknown' => 'try' );
		}
		$why  = self::why( $n );
		$wait = $n['waiting'] ? ' Waiting for approval: ' . $n['waiting'] . '.' : '';
		if ( ! $why ) {
			return $t::item( 'settings-comments', 'fix', $title, $only . 'No comment was approved here.' . $wait, 'comments-off' );
		}
		// Pingbacks go by themselves. What people use is no work for anybody, but the button is there.
		return $t::item( 'settings-comments', array( 'comments' ) === $on ? 'info' : 'fix', $title, $only . 'Comments stay on: ' . $why . '.' . $wait . ' A person can turn them off with the button.', 'comments-off' );
	}

	/**
	 * The point about what is here already. A person decides: a blog can want comments.
	 *
	 * The links open the edit screen, and there is a button too. The setting "Discussion" is easy to miss: in the classic editor, in Divi with that
	 * editor and for a file, WordPress hides its box until somebody ticks it in "Screen Options", and where a plugin took the comments away from a
	 * kind of post it is not there at all.
	 *
	 * @return array Item.
	 */
	public static function old() {
		global $wpdb;
		$t = 'GuardNgin_Tools';
		$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE " . self::OPEN ); // phpcs:ignore WordPress.DB.PreparedSQL -- a constant.
		if ( ! $n ) {
			return $t::item( 'settings-open-comments', 'ok', 'No old post accepts comments' );
		}
		return $t::tip(
			'settings-open-comments',
			'Old posts, pages and files that still accept comments: ' . $n,
			'The button closes them all. Comments that are there stay. To close only some, open them here: the setting is called "Discussion". When you do not see it, tick it under "Screen Options" at the top.',
			'Visitors can still write comments there, and this attracts spam.',
			'comments-close'
		) + GuardNgin_Edit_Links::to( self::open( GuardNgin_Edit_Links::MOST + 1 ), $n );
	}

	/**
	 * What accepts comments, pages first.
	 *
	 * @param int $most So many.
	 * @return array Numbers of posts.
	 */
	public static function open( $most ) {
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE " . self::OPEN . " ORDER BY FIELD(post_type,'page','post','project','attachment'), ID DESC LIMIT " . (int) $most ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- a constant and a number.
	}

	/**
	 * What to set. It looks again now: the point can be some days old, or from a version that did not ask for comments.
	 *
	 * @param bool $auto No person has clicked.
	 * @return array Option => value, and the text for History.
	 */
	public static function off( $auto ) {
		$new = array(
			'default_pingback_flag' => '0',
			'default_ping_status'   => 'closed',
		);
		$why = $auto && self::accept() ? self::why( self::count() ) : '';
		return $why ? array( $new, 'Pingbacks are off for new posts. Comments stay on: ' . $why . '.' ) : array( $new + array( 'default_comment_status' => 'closed' ), 'Comments and pingbacks are off for new posts.' );
	}

	/**
	 * After Undo: a post that was written in between has a setting of its own. Nobody knows which of them a person has closed, so
	 * they stay as they are, and the message says it.
	 *
	 * @param array $line Line of the log.
	 * @return string With a space before it. Empty = there is none.
	 */
	public static function between( $line ) {
		global $wpdb;
		$say = '';
		foreach ( array(
			'comments'  => array( 'default_comment_status', 'comment_status', 'comment', 'Comments' ),
			'pingbacks' => array( 'default_ping_status', 'ping_status', 'pingback', 'Pings' ),
		) as $what => $a ) {
			if ( ! isset( $line['old'][ $a[0] ] ) || 'open' !== $line['old'][ $a[0] ] ) {
				continue;
			}
			$types = array();
			foreach ( get_post_types() as $type ) {
				// Pages, for example, start without comments anyway.
				'open' === get_default_comment_status( $type, $a[2] ) && $types[] = esc_sql( $type );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL -- the column is from the list above, the types are escaped.
			$n = $types ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_status IN ('publish','future','draft','pending','private') AND post_date >= %s AND $a[1] <> 'open' AND post_type IN ('" . implode( "','", $types ) . "')", wp_date( 'Y-m-d H:i:s', $line['time'] ) ) ) : 0;
			if ( ! is_numeric( $n ) || $wpdb->last_error ) {
				$say .= ' Posts that were written in between can still have ' . $what . ' off. They could not be counted.';
			} elseif ( $n ) {
				$say .= ' Posts that were written in between and still have ' . $what . ' off: ' . (int) $n . '. In the list of posts, "Bulk actions > Edit > ' . $a[3] . '" turns them on.';
			}
		}
		return $say;
	}
}
