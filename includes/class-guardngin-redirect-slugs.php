<?php
/**
 * Somebody changes the address of a page, a post, a product or a category in the editor: the old address leads to the new one by itself.
 *
 * It compares the whole address before and after, so a new parent, another category in the address or another date count too. Only for what
 * is public before and after. This runs while somebody saves, so nothing is asked of the website here: the check at night does that.
 *
 * WordPress has something like this for posts itself (_wp_old_slug), but not for pages, categories and children. It comes after GuardNgin on
 * the same hook, so the two do not get in each other's way.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Redirect_Slugs
 */
class GuardNgin_Redirect_Slugs {

	/** Addresses before the change. "p12" or "t12" => address. @var array */
	private static $was = array();

	/**
	 * A post is saved now.
	 *
	 * @param int $id Post.
	 */
	public static function before_post( $id ) {
		unset( self::$was[ 'p' . $id ] );
		$post = get_post( $id );
		if ( self::is_public( $post ) ) {
			self::$was[ 'p' . $id ] = (string) get_permalink( $post );
		}
	}

	/**
	 * It is saved, with its categories.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function after_post( $post ) {
		if ( ! is_object( $post ) || ! isset( self::$was[ 'p' . $post->ID ] ) ) {
			return;
		}
		$was = self::$was[ 'p' . $post->ID ];
		unset( self::$was[ 'p' . $post->ID ] );
		if ( self::is_public( $post ) ) {
			self::moved( $was, (string) get_permalink( $post ), is_post_type_hierarchical( $post->post_type ) && self::has_children( $post->ID, $post->post_type ) );
		}
	}

	/**
	 * A category is saved now.
	 *
	 * @param int    $id       Category.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function before_term( $id, $taxonomy ) {
		unset( self::$was[ 't' . $id ] );
		$link = is_taxonomy_viewable( $taxonomy ) ? get_term_link( (int) $id, $taxonomy ) : '';
		if ( is_string( $link ) && '' !== $link ) {
			self::$was[ 't' . $id ] = $link;
		}
	}

	/**
	 * It is saved.
	 *
	 * @param int    $id       Category.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function after_term( $id, $taxonomy ) {
		if ( ! isset( self::$was[ 't' . $id ] ) ) {
			return;
		}
		$was  = self::$was[ 't' . $id ];
		$link = get_term_link( (int) $id, $taxonomy );
		unset( self::$was[ 't' . $id ] );
		if ( is_string( $link ) ) {
			// Its own pages 2, 3 and so on have the address too, and its children.
			self::moved( $was, $link, true );
		}
	}

	/**
	 * Is it public, with an address of its own?
	 *
	 * @param WP_Post|null $post Post.
	 * @return bool
	 */
	private static function is_public( $post ) {
		return $post && 'publish' === $post->post_status && '' === (string) $post->post_password && GuardNgin_Tools::is_seen( $post->post_type ) && get_option( 'permalink_structure' );
	}

	/**
	 * Does a page have pages below it?
	 *
	 * @param int    $id   Page.
	 * @param string $type Type.
	 * @return bool
	 */
	private static function has_children( $id, $type ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_parent = %d AND post_type = %s AND post_status = 'publish' LIMIT 1", $id, $type ) );
	}

	/**
	 * An address has changed.
	 *
	 * @param string $old   Address before.
	 * @param string $new   Address now.
	 * @param bool   $below There is more below it, which moved along.
	 */
	public static function moved( $old, $new, $below = false ) {
		$g = 'GuardNgin_Redirects';
		if ( $old === $new || ! $g::is_own( $old ) || ! $g::is_own( $new ) || strpos( $old . $new, '?' ) || $g::parts( $old ) === $g::parts( $new ) || ( $g::TABLES !== $g::state()['v'] && ! GuardNgin_Redirect_List::ready() ) ) {
			return;
		}
		// What led away from the new address has done its work: there is a page now.
		$n = self::free( $new, $below );
		if ( $g::other() ) {
			return; // Redirection has something of its own for this, and it answers first.
		}
		$done = 0;
		foreach ( $below ? array( 'one', 'rest' ) : array( 'one' ) as $kind ) {
			$row = GuardNgin_Redirect_List::clean( array( 'old' => $old, 'new' => $new, 'kind' => $kind, 'made' => 'slug', 'note' => 'The address was changed in the editor' ) );
			if ( ! is_object( $row ) || self::is_page( $row->old ) ) {
				continue; // The address belongs to another page now, or it is one of WordPress.
			}
			$row->early = 0;
			$twin       = GuardNgin_Redirect_List::same_old( $row );
			if ( $twin ) {
				// It was a page until now, so what stood here did nothing. A person has not made it for this.
				$row->visits = $twin->visits;
				$row->last   = $twin->last;
			}
			$done += (int) ( $twin ? GuardNgin_Redirect_List::update( (int) $twin->id, $row ) : (bool) GuardNgin_Redirect_List::insert( $row ) );
			self::below( $row );
		}
		$done && GuardNgin_Redirect_List::forget( array( $g::parts( $old )[0] ), $below ? 2 : 1 );
		if ( $done || $n ) {
			GuardNgin_Events::add( 'guard', 'redirect-slug', 'info', $done ? 'An address was changed, and the old one leads to the new one now' : 'An address was changed back, and its redirect is gone', array( 'old' => GuardNgin_Redirect_Test::read( $old ), 'new' => GuardNgin_Redirect_Test::read( $new ) ) );
		}
	}

	/**
	 * A page has this address now: redirects from it go. One that a person made is only switched off.
	 *
	 * @param string $url   Address.
	 * @param bool   $below There are more pages below it.
	 * @return int How many.
	 */
	private static function free( $url, $below ) {
		$g    = 'GuardNgin_Redirects';
		$gone = array();
		$off  = array();
		foreach ( $below ? array( 'one', 'rest' ) : array( 'one' ) as $kind ) {
			$row = (object) array( 'old' => $g::coded( $g::parts( $url )[0] ), 'kind' => $kind, 'query' => 'any', 'strict' => 0 );
			$is  = GuardNgin_Redirect_List::same_old( $row );
			if ( $is && in_array( $is->made, array( 'slug', 'found' ), true ) ) {
				$gone[] = (int) $is->id;
			} elseif ( $is && $is->active ) {
				$off[] = (int) $is->id;
			}
		}
		if ( $gone ) {
			// Not remove(): that would remember that nobody wants one here.
			GuardNgin_Redirect_List::change(
				static function () use ( $gone, $g ) {
					global $wpdb;
					$table = $g::table();
					$wpdb->query( "DELETE FROM `$table` WHERE id IN (" . implode( ',', $gone ) . ')' ); // phpcs:ignore WordPress.DB -- numbers.
				}
			);
		}
		$off && GuardNgin_Redirect_List::set( $off, array( 'active' => 0, 'note' => 'Switched off: a page has this address now' ) );
		return count( $gone ) + count( $off );
	}

	/**
	 * A page below an address that was moved gets another address: /old/x leads to /new/x, and that one is gone now. So /old/x gets its own
	 * redirect to the last address.
	 *
	 * @param object $row The new redirect.
	 */
	private static function below( $row ) {
		global $wpdb;
		$g     = 'GuardNgin_Redirects';
		$table = $g::table();
		$path  = $g::parts( $row->old )[0];
		$keys  = array();
		$at    = '';
		foreach ( explode( '/', trim( $path, '/' ) ) as $part ) {
			$at    .= '/' . $part;
			$keys[] = $g::key( $at );
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE t IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ") AND kind = 'rest' AND active = 1 AND made = 'slug' LIMIT 20", ...$keys ) ) as $one ) { // phpcs:ignore WordPress.DB
			$to   = rtrim( $g::parts( $one->new )[0], '/' );
			$rest = substr( rtrim( $path, '/' ), strlen( $to ) );
			if ( '' === $rest ) {
				if ( 'rest' === $row->kind && $one->old !== $row->new ) {
					// The whole branch has moved once more.
					$one->new = $row->new;
					GuardNgin_Redirect_List::update( (int) $one->id, $one );
				}
				continue;
			}
			$new  = GuardNgin_Redirect_List::clean( array( 'old' => trailingslashit( rtrim( $one->old, '/' ) . $g::coded( $rest ) ), 'new' => $row->new, 'kind' => $row->kind, 'made' => 'slug', 'note' => 'The address was changed in the editor' ) );
			if ( is_object( $new ) && ! GuardNgin_Redirect_List::same_old( $new ) && ! self::is_page( $new->old ) ) {
				GuardNgin_Redirect_List::insert( $new );
			}
		}
	}

	/**
	 * Does WordPress have something public at this address? Without a request.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function is_page( $path ) {
		return url_to_postid( GuardNgin_Redirects::absolute( $path ) ) > 0;
	}
}
