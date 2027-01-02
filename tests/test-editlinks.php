<?php
/**
 * Points that name pages, posts and files, with a link to the place where a person changes them. And the button that closes comments under what is here
 * already. lane less-notices.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'house' ) as $gn_file ) {
	require_once $gn_file;
}
class_exists( 'GuardNgin_Check_Settings', false ) || require GUARDNGIN_DIR . 'includes/checks/settings.php';
if ( ! function_exists( 'get_edit_post_link' ) ) {
	/** Number 7 belongs to somebody else. */
	function get_edit_post_link( $id, $how = '' ) {
		return 7 === $id ? null : "https://www.example.com/wp-admin/post.php?post=$id&action=edit";
	}
}
if ( ! function_exists( 'get_post_type_object' ) ) {
	function get_post_type_object( $type ) {
		return (object) array( 'labels' => (object) array( 'singular_name' => ucfirst( $type ) ) );
	}
}
if ( ! function_exists( 'clean_post_cache' ) ) {
	function clean_post_cache( $id ) {
		$GLOBALS['cleaned'][] = $id;
	}
}

/** A table of posts: number => kind, open or closed, state. */
class Posts_Db extends Fake_Db {
	public $posts_of = array();
	public $deaf     = false; // It says yes and writes nothing.
	public $dead     = '';    // PHP dies at this moment.
	private function text( $q ) {
		$sql = is_array( $q ) ? vsprintf( str_replace( array( '%s', '%d' ), array( "'%s'", '%d' ), $q[0] ), isset( $q[1][0] ) && is_array( $q[1][0] ) ? $q[1][0] : $q[1] ) : (string) $q;
		return $sql;
	}
	private function open() {
		return array_keys( array_filter( $this->posts_of, static function ( $p ) {
			return 'open' === $p[1] && in_array( $p[0], array( 'page', 'post', 'attachment', 'project' ), true ) && in_array( $p[2], array( 'publish', 'inherit' ), true );
		} ) );
	}
	private function in( $sql ) {
		return preg_match( '~ID IN \(([\d,]+)\)~', $sql, $m ) ? array_map( 'intval', explode( ',', $m[1] ) ) : array();
	}
	public function get_var( $q ) {
		$sql = $this->text( $q );
		if ( $this->in( $sql ) ) {
			preg_match( "~comment_status = '(\w+)'~", $sql, $m );
			return (string) count( array_filter( $this->in( $sql ), function ( $id ) use ( $m ) {
				return isset( $this->posts_of[ $id ] ) && $m[1] === $this->posts_of[ $id ][1];
			} ) );
		}
		return false !== strpos( $sql, "comment_status = 'open'" ) ? (string) count( $this->open() ) : parent::get_var( $q );
	}
	public function get_col( $q ) {
		$sql = $this->text( $q );
		if ( ! preg_match( '~ORDER BY FIELD.* LIMIT (\d+)$~', $sql, $m ) ) {
			return parent::get_col( $q );
		}
		$ids = $this->open();
		usort( $ids, function ( $a, $b ) {
			$at = array( 'page' => 1, 'post' => 2, 'project' => 3, 'attachment' => 4 );
			return array( $at[ $this->posts_of[ $a ][0] ], $b ) <=> array( $at[ $this->posts_of[ $b ][0] ], $a );
		} );
		return array_map( 'strval', array_slice( $ids, 0, (int) $m[1] ) );
	}
	public function query( $q ) {
		$sql = $this->text( $q );
		if ( ! preg_match( "~^UPDATE wp_posts SET comment_status = '(\w+)' WHERE comment_status = '(\w+)'~", $sql, $m ) ) {
			return parent::query( $q );
		}
		if ( $this->dead ) {
			$this->dead = '';
			throw new Error( 'killed' );
		}
		foreach ( $this->deaf ? array() : $this->in( $sql ) as $id ) {
			if ( isset( $this->posts_of[ $id ] ) && $m[2] === $this->posts_of[ $id ][1] ) {
				$this->posts_of[ $id ][1] = $m[1];
			}
		}
		return 1;
	}
	/** Kind of each that is open. */
	public function says() {
		return $this->open();
	}
}

/** Such a website. */
function posts_site( $posts ) {
	$db           = new Posts_Db();
	$db->posts_of = $posts;
	$GLOBALS['stub_full'] = array();
	foreach ( $posts as $id => $p ) {
		$GLOBALS['stub_full'][ $id ] = (object) array( 'ID' => $id, 'post_type' => $p[0], 'post_title' => isset( $p[3] ) ? $p[3] : ucfirst( $p[0] ) . " $id", 'post_status' => $p[2], 'post_modified_gmt' => '2020-01-01 00:00:00' );
	}
	$db->rows        = array_map( static function ( $p ) {
		return array( 'post_type' => $p[0] );
	}, $posts );
	$was             = $GLOBALS['wpdb'];
	$GLOBALS['wpdb'] = $db;
	return $was;
}

group( 'edit links: names with links', static function () {
	$l   = 'GuardNgin_Edit_Links';
	$was = posts_site( array( 3 => array( 'page', 'open', 'publish', 'Tea &amp; <b>Coffee</b>' ), 4 => array( 'attachment', 'open', 'inherit', '' ), 7 => array( 'post', 'open', 'publish', 'Of another' ) ) );
	same( 'no posts, nothing', array( array(), '' ), array( $l::to( array( 0, '' ) ), $l::html( array( 'id' => 'x' ) ) ) );
	$html = $l::html( $l::to( array( 3, 3, '4', 7, 99 ) ) );
	same( 'each with its kind, and a link only for who may change it', array( 1, 1, 1, 3, 0 ), array(
		substr_count( $html, '<li><a href="https://www.example.com/wp-admin/post.php?post=3&amp;action=edit">Tea &amp; Coffee</a> <span>Page</span></li>' ),
		substr_count( $html, '>Without a title, number 4</a> <span>File</span></li>' ),
		substr_count( $html, '<li>Of another <span>Post</span></li>' ),
		substr_count( $html, '<li>' ),
		substr_count( $html, 'more' ),
	) );
	$many = array();
	foreach ( range( 1, 22 ) as $n ) {
		$many[ $n ] = array( $n > 10 ? 'attachment' : 'page', 'open', 'publish' );
	}
	posts_site( $many );
	$item = $l::to( range( 1, 22 ) );
	same( 'only the first ones are kept', array( 22, 11 ), array( $item['posts'][0], count( $item['posts'][1] ) ) );
	$html = $l::html( $item );
	same( 'ten names, and where the others are', array( 11, 1 ), array( substr_count( $html, '<li>' ), preg_match( '~upload\.php\?mode=list">and 12 more</a></li></ul>$~', $html ) ) );
	same( 'a place', 1, preg_match( '~^<p><a href="[^"]*options-privacy\.php">Choose the page</a></p>$~', $l::html( $l::at( 'options-privacy.php', 'Choose the page' ) ) ) );
	$ids                   = isset( $GLOBALS['law']['ids'] ) ? $GLOBALS['law']['ids'] : array();
	$GLOBALS['law']['ids'] = array( '/tea/' => 12 ); // See url_to_postid() in stubs.php.
	same( 'addresses of this website', array( 12 ), $l::of( array( 'https://www.example.com/tea/', '/tea/', 'https://www.example.com/gone/', null ) ) );
	$GLOBALS['law']['ids'] = $ids;
	same( 'what an older version has saved', '', $l::html( array( 'posts' => 5, 'go' => 'x' ) ) );
	$GLOBALS['wpdb'] = $was;
	unset( $GLOBALS['stub_full'] );
} );

group( 'edit links: old posts that accept comments', static function () {
	$f    = 'GuardNgin_Fixes';
	$keep = $GLOBALS['options'];
	$was  = posts_site( array( 1 => array( 'post', 'open', 'publish' ), 2 => array( 'page', 'open', 'publish', 'About us' ), 3 => array( 'product', 'open', 'publish' ), 4 => array( 'attachment', 'open', 'inherit' ), 5 => array( 'post', 'closed', 'publish' ), 6 => array( 'post', 'open', 'draft' ) ) );
	$db   = $GLOBALS['wpdb'];
	$i    = GuardNgin_Comments::old();
	same( 'the point: pages first, no product, no draft', array( 'tip', 'Old posts, pages and files that still accept comments: 3', 'comments-close', array( 3, array( 2, 1, 4 ) ) ), array( $i['status'], $i['title'], $i['fix'], $i['posts'] ) );
	$html = gn_place( 'recommendations', $i );
	same( 'the screen: names, and the button', array( 1, 1 ), array( substr_count( $html, 'post=2&amp;action=edit">About us</a>' ), substr_count( $html, 'data-fix="comments-close"' ) ) );
	same( 'never by itself', false, $f::all()['comments-close']['auto'] );
	$r = $f::apply( 'comments-close', 'anna' );
	same( 'closed: only these', array( true, array(), 'open', 'open' ), array( $r['ok'], $db->says(), $db->posts_of[3][1], $db->posts_of[6][1] ) );
	same( 'and the point is fine', 'ok', GuardNgin_Comments::old()['status'] );
	$line = array_values( $f::log() )[0];
	$r    = $f::undo( $line['key'] );
	same( 'Undo: the same ones, and number 5 stays closed', array( true, array( 1, 2, 4 ), 'closed' ), array( $r['ok'], $db->says(), $db->posts_of[5][1] ) );
	$db->deaf = true;
	$r        = $f::apply( 'comments-close', 'anna' );
	same( 'the database does not save it: said', array( false, 1, array( 1, 2, 4 ) ), array( $r['ok'], substr_count( $r['message'], 'Everything is as before.' ), $db->says() ) );
	$db->deaf = false;
	same( 'PHP stopped: it goes on', array( true, array() ), array( GuardNgin_Comments_Close::finish( array(), array( 'posts' => array( 1, 2, 4 ) ), false )['ok'], $db->says() ) );
	same( 'PHP stopped every time: back', array( false, array( 1, 2, 4 ) ), array( GuardNgin_Comments_Close::finish( array(), array( 'posts' => array( 1, 2, 4 ) ), true )['ok'], $db->says() ) );
	$GLOBALS['wpdb']    = $was;
	$GLOBALS['options'] = $keep;
	unset( $GLOBALS['stub_full'] );
} );
