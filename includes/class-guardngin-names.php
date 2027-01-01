<?php
/**
 * The public name of a person is exactly the login name: then every visitor can read half of the login.
 *
 * WordPress gives a new account its login name as public name, and most people never change it. GuardNgin writes the first and last name there,
 * and the name of the website when they are empty. Only for people who work on the website, each of them once, and never when somebody has
 * chosen a name. Nothing else of the account changes: not the login, and not the address of the author page.
 *
 * In the options are only numbers of accounts and short sums. The name of before is the login name, so nobody has to keep it.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Names
 */
class GuardNgin_Names {

	const FIX = 'public-name';

	/** Option: numbers of the accounts that had their turn. Who wants the old name back keeps it, also when it was not with Undo. */
	const DONE = 'guardngin_names_done';

	/** Who works on a website. Never members or customers: their next review would stand there with the name of the website. */
	const ROLES = array( 'administrator', 'editor', 'author', 'contributor', 'shop_manager' );

	/** So many people in one round. Each one has a line in History, and that keeps 100 lines of all fixes. */
	const PART = 20;

	/** So many are read at most. */
	const MOST = 2000;

	// ---------------------------------------------------------------- Who.

	/**
	 * Everybody who works here and whose public name is the login name, also when only large and small letters differ.
	 *
	 * @return array|null Rows with ID, user_login, display_name. Null = the database did not answer.
	 */
	private static function rows() {
		global $wpdb;
		$roles = self::ROLES;
		if ( get_option( 'users_can_register' ) ) {
			// Here strangers become authors by themselves, so they are members.
			$roles = array_diff( $roles, array( (string) get_option( 'default_role' ) ) );
		}
		$args = array( $wpdb->get_blog_prefix() . 'capabilities' );
		foreach ( $roles as $role ) {
			$args[] = '%' . $wpdb->esc_like( '"' . $role . '"' ) . '%';
		}
		$args[] = self::MOST;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT u.ID, u.user_login, u.display_name FROM $wpdb->usermeta m JOIN $wpdb->users u ON u.ID = m.user_id WHERE m.meta_key = %s AND u.display_name = u.user_login AND ( " . implode( ' OR ', array_fill( 0, count( $roles ), 'm.meta_value LIKE %s' ) ) . ' ) ORDER BY u.ID LIMIT %d', $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			return null;
		}
		$out = array();
		// Who can do the same as an administrator, with another role.
		foreach ( array_merge( $rows, (array) GuardNgin_Strong::others() ) as $u ) {
			if ( 0 === strcasecmp( $u->user_login, $u->display_name ) ) {
				$out[ (int) $u->ID ] = $u;
			}
		}
		return $out;
	}

	/**
	 * The same people, by what happens with them.
	 *
	 * @return array|null todo = id => array( login, new name ), ask = logins for a person, kept = logins that somebody wants so.
	 */
	public static function people() {
		$rows = self::rows();
		if ( null === $rows ) {
			return null;
		}
		$done = self::done();
		$main = ! is_multisite() || is_main_site(); // The accounts are the same ones in all websites of a network.
		$out  = array( 'todo' => array(), 'ask' => array(), 'kept' => array() );
		foreach ( $rows as $id => $u ) {
			if ( in_array( $id, $done, true ) ) {
				$out['kept'][] = $u->user_login;
				continue;
			}
			// "Kim" for the login "kim": somebody wrote that.
			$name = $main && $u->user_login === $u->display_name ? self::name( $id, $u->user_login ) : '';
			if ( '' === $name ) {
				$out['ask'][] = $u->user_login;
			} else {
				$out['todo'][ $id ] = array( $u->user_login, $name );
			}
		}
		return $out;
	}

	/**
	 * A better public name.
	 *
	 * @param int    $id    Number of the account.
	 * @param string $login Login name.
	 * @return string As WordPress saves it. Empty = there is none.
	 */
	private static function name( $id, $login ) {
		foreach ( array( get_user_meta( $id, 'first_name', true ) . ' ' . get_user_meta( $id, 'last_name', true ), (string) get_option( 'blogname' ) ) as $name ) {
			$name = wp_strip_all_tags( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) );
			$name = trim( mb_substr( trim( (string) preg_replace( '~\s+~u', ' ', $name ) ), 0, 100 ) );
			// An email address is no name.
			if ( '' === $name || 0 === strcasecmp( $name, $login ) || false !== strpos( $name, '@' ) ) {
				continue;
			}
			$name = trim( (string) apply_filters( 'pre_user_display_name', $name ) ); // What WordPress does before it saves one.
			if ( '' !== $name && 0 !== strcasecmp( $name, $login ) ) {
				return $name;
			}
		}
		return '';
	}

	// ---------------------------------------------------------------- The point.

	/**
	 * The point.
	 *
	 * @return array|null Null = nothing to say. When the database does not answer, the point about the administrators says it.
	 */
	public static function item() {
		$t = 'GuardNgin_Tools';
		$p = self::people();
		if ( ! $p ) {
			return null;
		}
		if ( $p['todo'] ) {
			return $t::item( 'security-display-name', 'fix', 'The public name shows the login name: ' . count( $p['todo'] ), $t::join( array_column( $p['todo'], 0 ) ) . '. GuardNgin writes the first and last name there, or the name of the website when they are empty. The login and the address of the author page stay. It does this by itself in the next night.', self::FIX );
		}
		if ( $p['ask'] ) {
			return $t::item( 'security-display-name', 'ask', 'Another public name is needed: ' . count( $p['ask'] ), $t::join( $p['ask'] ) . '. It is the login name, and GuardNgin could not choose a better one by itself. Choose another "Display name publicly as" in the profile.' );
		}
		return $p['kept'] ? $t::item( 'security-display-name', 'info', 'The public name is the login name, as somebody wanted: ' . count( $p['kept'] ), $t::join( $p['kept'] ) . '. GuardNgin had changed it once, and somebody took that back.' ) : null;
	}

	// ---------------------------------------------------------------- The fix.

	/**
	 * Give the next people another public name.
	 *
	 * @return array For GuardNgin_Fixes.
	 */
	public static function change() {
		$no = static function ( $message ) {
			return array( 'ok' => false, 'message' => $message . ' Nothing was changed.', 'later' => true );
		};
		$p = self::people();
		if ( null === $p ) {
			return $no( 'The database did not answer.' );
		}
		if ( ! $p['todo'] ) {
			return $no( $p['ask'] && is_multisite() && ! is_main_site() ? 'The main website of this network takes care of the names.' : 'GuardNgin found nobody whose public name it can change.' );
		}
		$part   = array_slice( $p['todo'], 0, self::PART, true );
		GuardNgin_Pace::rest();
		// lane gentle: each page is opened before the change and after it, in one request. So its rests come after that, and when the pages are
		// slow, only as many are opened as it has the time for. The home page always.
		return GuardNgin_Pace::together(
			static function () use ( $p, $part, $no ) {
				return self::in_one( $p, $part, $no );
			}
		);
	}

	/**
	 * The change and the look at the pages before it and after it.
	 *
	 * @param array    $p    See people().
	 * @param array    $part Those who have their turn: number => old name, new name.
	 * @param callable $no   Gets a sentence, gives the answer for "nothing was changed".
	 * @return array For GuardNgin_Fixes.
	 */
	private static function in_one( $p, $part, $no ) {
		$before = self::look( self::pages( array_keys( $part ) ), true );
		$home   = current( $before );
		if ( 200 !== $home['code'] ) {
			return $no( 'The website ' . GuardNgin_Tools::answer( $home ) . ' before the change.' ) + ( $home['code'] ? array() : array( 'unsure' => true ) );
		}
		$new = array();
		foreach ( $part as $id => $one ) {
			$new[ $id ] = self::sum( $one[1] );
		}
		if ( ! GuardNgin_Fixes::note( array(), array( 'people' => $new ) ) ) {
			return $no( 'The database did not keep the note for Undo.' );
		}
		foreach ( $part as $id => $one ) {
			self::write( $id, $one[0], $one[1] );
		}
		return self::proven( $new, $before, count( $p['todo'] ) > count( $part ) );
	}

	/**
	 * Are the names there, and does the website open as before? No = all of them go back.
	 *
	 * @param array $new    Number of the account => sum of the new name.
	 * @param array $before Address => answer from before the change.
	 * @param bool  $more   Do others wait for the next round?
	 * @return array For GuardNgin_Fixes.
	 */
	private static function proven( $new, $before, $more = false ) {
		$is = array();
		foreach ( self::read( array_keys( $new ) ) as $id => $u ) {
			if ( self::sum( $u->display_name ) === $new[ $id ] ) {
				$is[ $id ] = $u;
			}
		}
		if ( ! $is ) {
			return array( 'ok' => false, 'message' => 'The new names are not in the database. Everything is as before.', 'later' => true );
		}
		$why = '';
		$no  = false;
		foreach ( self::look( array_keys( $before ) ) as $url => $r ) {
			$b = $before[ $url ];
			// Without a look before the change only the home page counts: an author page can be closed here.
			if ( $r['code'] !== ( $b ? $b['code'] : 200 ) ) {
				$why = 'The website ' . GuardNgin_Tools::answer( $r ) . ' after the change.';
				$no  = ! $r['code'];
				break;
			}
			if ( $b && strlen( $r['body'] ) < 0.9 * strlen( $b['body'] ) ) {
				$why = 'A page was not complete after the change.';
				break;
			}
		}
		if ( $why ) {
			self::back( $is );
			return array( 'ok' => false, 'message' => $why . ' The old names are back.', 'later' => true ) + ( $no ? array( 'unsure' => true ) : array() );
		}
		// First this: whoever gets the old name back from now on keeps it.
		update_option( self::DONE, array_values( array_unique( array_merge( self::done(), array_keys( $is ) ) ) ), false );
		GuardNgin_Output::fresh();
		$more && GuardNgin_Fixes::more_to_come( 'security-display-name' );
		$lines = array();
		foreach ( $is as $id => $u ) {
			$lines[] = array( 'message' => 'The public name of ' . $u->user_login . ' is "' . html_entity_decode( $u->display_name, ENT_QUOTES, 'UTF-8' ) . '" now. Before, every visitor could read the login name there. The login and the address of the author page did not change.', 'old' => array(), 'new' => array( 'people' => array( $id => $new[ $id ] ) ) );
		}
		$own = array_shift( $lines );
		return array( 'ok' => true ) + $own + ( $lines ? array( 'each' => $lines ) : array() );
	}

	/**
	 * PHP was stopped after the note: test what is there, or take it back. Who has no new name yet gets it in the next round.
	 *
	 * @param array $old  Nothing.
	 * @param array $new  people.
	 * @param bool  $back No test any more, only back.
	 * @return array For GuardNgin_Fixes.
	 */
	public static function finish( $old, $new, $back ) {
		if ( $back ) {
			$is = array();
			foreach ( self::read( array_keys( $new['people'] ) ) as $id => $u ) {
				if ( self::sum( $u->display_name ) === $new['people'][ $id ] ) {
					$is[ $id ] = $u;
				}
			}
			self::back( $is );
			return array( 'ok' => false, 'message' => 'The test stopped every time, so the old names are back.', 'later' => true );
		}
		return self::proven( $new['people'], array( home_url( '/' ) => array() ) );
	}

	/**
	 * Undo for the person of this line. Not when somebody has changed the name since.
	 *
	 * @param array $line Line of the log.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		$id  = (int) key( $line['new']['people'] );
		$all = self::read( array( $id ) );
		if ( ! isset( $all[ $id ] ) ) {
			return array( 'ok' => false, 'message' => 'This account is not there any more. Nothing was put back.' );
		}
		if ( self::sum( $all[ $id ]->display_name ) !== current( $line['new']['people'] ) ) {
			return array( 'ok' => false, 'message' => 'The public name was changed again after this. Nothing was put back.' );
		}
		self::back( $all );
		$all = self::read( array( $id ) );
		if ( ! isset( $all[ $id ] ) || $all[ $id ]->display_name !== $all[ $id ]->user_login ) {
			return array( 'ok' => false, 'message' => 'The database did not save the old name.' );
		}
		GuardNgin_Output::fresh();
		return array( 'ok' => true, 'message' => 'The public name of ' . $all[ $id ]->user_login . ' is the login name again. GuardNgin does not change it any more.' );
	}

	// ---------------------------------------------------------------- Small parts.

	/**
	 * Numbers of the accounts that had their turn.
	 *
	 * @return array
	 */
	private static function done() {
		return array_map( 'intval', (array) get_option( self::DONE, array() ) );
	}

	/**
	 * Short sum of a name: enough to see that it is another one.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function sum( $name ) {
		return substr( sha1( $name ), 0, 12 );
	}

	/**
	 * These accounts as they are in the database now.
	 *
	 * @param array $ids Numbers.
	 * @return array Number => row.
	 */
	private static function read( $ids ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( "SELECT ID, user_login, display_name FROM $wpdb->users WHERE ID IN ( " . implode( ',', array_map( 'intval', $ids ) ) . ' )' ) as $u ) { // phpcs:ignore WordPress.DB.PreparedSQL -- numbers.
			$out[ (int) $u->ID ] = $u;
		}
		return $out;
	}

	/**
	 * Write one name, and only over the one that was read. Not with wp_update_user(): that saves the whole account again, also the name in the
	 * address of the author page, and other plugins send emails then.
	 *
	 * @param int    $id   Number of the account.
	 * @param string $from Name until now.
	 * @param string $to   New name.
	 */
	private static function write( $id, $from, $to ) {
		global $wpdb;
		$wpdb->update( $wpdb->users, array( 'display_name' => $to ), array( 'ID' => $id, 'display_name' => $from ) );
		clean_user_cache( $id );
	}

	/**
	 * The login name is the public name again.
	 *
	 * @param array $rows Rows of read().
	 */
	private static function back( $rows ) {
		foreach ( $rows as $id => $u ) {
			self::write( $id, $u->display_name, $u->user_login );
		}
	}

	/**
	 * Pages where such a name can stand: the home page, the newest post of one of these people, and the author page of that one.
	 *
	 * @param array $ids Numbers of accounts.
	 * @return array Addresses, the home page first.
	 */
	private static function pages( $ids ) {
		global $wpdb;
		$out = array( home_url( '/' ) );
		$row = $wpdb->get_row( "SELECT ID, post_author FROM $wpdb->posts WHERE post_author IN ( " . implode( ',', array_map( 'intval', $ids ) ) . " ) AND post_type = 'post' AND post_status = 'publish' AND post_password = '' ORDER BY ID DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL -- numbers.
		if ( $row ) {
			$out[] = get_permalink( (int) $row->ID );
			$out[] = get_author_posts_url( (int) $row->post_author );
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/**
	 * Open pages as a visitor, never from a page cache.
	 *
	 * @param array $pages Addresses.
	 * @param bool  $twice lane gentle: they are opened a second time in this request, so one more only when there is time for all of that.
	 * @return array Address => answer.
	 */
	private static function look( $pages, $twice = false ) {
		$out  = array();
		$all  = 0;
		$long = GuardNgin_Pace::usual();
		foreach ( $pages as $url ) {
			$has = GuardNgin_Htaccess::cap( GuardNgin_Job::cap( GuardNgin_Job::left() ) ) - 3;
			if ( $twice && $out && $has < 1.2 * $all + 2.2 * $long ) {
				break;
			}
			$from        = GuardNgin_Htaccess::now();
			$out[ $url ] = GuardNgin_Tools::get( add_query_arg( 'guardngin-look', wp_generate_password( 8, false ), $url ) );
			$took        = GuardNgin_Htaccess::now() - $from;
			$all        += $took;
			$long        = max( $long, $took );
		}
		return $out;
	}
}
