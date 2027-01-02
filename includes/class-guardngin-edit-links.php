<?php
/**
 * A point that speaks of pages, posts, images or products names them, and each name opens the place where a person changes it.
 *
 * The check keeps only their numbers. The titles and the links are made when somebody looks: then they are right, and nobody gets a link
 * that WordPress would refuse.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Edit_Links
 */
class GuardNgin_Edit_Links {

	/** So many have a name. The others are behind one link. */
	const MOST = 10;

	/**
	 * For a check: these posts belong to the point. Add it to the item.
	 *
	 * @param array $ids Numbers of posts of any kind, all or the first ones.
	 * @param int   $n   How many there are. 0 = these are all.
	 * @return array
	 */
	public static function to( $ids, $n = 0 ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
		$n   = max( (int) $n, count( $ids ) );
		// One more than have a name: its kind says which list has the others.
		return $ids ? array( 'posts' => array( $n, array_slice( $ids, 0, self::MOST + 1 ) ) ) : array();
	}

	/**
	 * For a check: the place in wp-admin where a person changes this.
	 *
	 * @param string $path  Path in wp-admin.
	 * @param string $label Words of the link.
	 * @return array
	 */
	public static function at( $path, $label ) {
		return array( 'go' => array( $path, $label ) );
	}

	/**
	 * The posts behind addresses of this website.
	 *
	 * @param array $urls Addresses.
	 * @return array Numbers.
	 */
	public static function of( $urls ) {
		$out = array();
		foreach ( array_slice( array_unique( array_filter( $urls, 'is_string' ) ), 0, self::MOST + 1 ) as $url ) {
			$url   = 0 === strpos( $url, '/' ) ? home_url( $url ) : $url;
			$home  = untrailingslashit( strtok( $url, '?#' ) ) === untrailingslashit( home_url() );
			$out[] = $home ? ( 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0 ) : url_to_postid( $url );
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/**
	 * For a screen.
	 *
	 * @param array $i Item.
	 * @return string HTML, escaped. Empty = the point has none.
	 */
	public static function html( $i ) {
		$go   = isset( $i['go'][1] ) && is_array( $i['go'] ) ? '<p><a href="' . esc_url( admin_url( $i['go'][0] ) ) . '">' . esc_html( $i['go'][1] ) . '</a></p>' : '';
		$rows = '';
		$n    = isset( $i['posts'][1] ) && is_array( $i['posts'][1] ) ? (int) $i['posts'][0] : 0;
		$ids  = $n ? $i['posts'][1] : array();
		foreach ( array_slice( $ids, 0, self::MOST ) as $id ) {
			$p = get_post( (int) $id );
			if ( ! $p ) {
				continue; // Deleted since the check.
			}
			$type  = get_post_type_object( $p->post_type );
			$kind  = 'attachment' === $p->post_type ? 'File' : ( $type ? $type->labels->singular_name : '' );
			$title = trim( wp_strip_all_tags( $p->post_title ) );
			$title = esc_html( '' === $title ? 'Without a title, number ' . $p->ID : html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) );
			$link  = get_edit_post_link( $p->ID, 'raw' );
			$rows .= '<li>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . $title . '</a>' : $title ) . ( $kind ? ' <span>' . esc_html( $kind ) . '</span>' : '' ) . '</li>';
		}
		if ( $rows && $n > self::MOST ) {
			$next  = isset( $ids[ self::MOST ] ) ? (string) get_post_type( $ids[ self::MOST ] ) : '';
			$list  = 'attachment' === $next ? 'upload.php?mode=list' : ( in_array( $next, array( '', 'post' ), true ) ? 'edit.php' : 'edit.php?post_type=' . rawurlencode( $next ) );
			$rows .= '<li><a href="' . esc_url( admin_url( $list ) ) . '">and ' . ( $n - self::MOST ) . ' more</a></li>';
		}
		return ( $rows ? '<ul class="gn-posts">' . $rows . '</ul>' : '' ) . $go;
	}
}
