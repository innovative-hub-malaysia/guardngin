<?php
/**
 * Tests of what the first round on a real website got wrong: the update cache of paid plugins, posts of a plugin that is
 * gone, new login keys together with a page cache, and a mailbox that refuses the login.
 *
 * @package GuardNgin
 */

if ( ! function_exists( 'step' ) ) {
	$GLOBALS['stop_at'] = 0;
	function step( $name ) {
		$GLOBALS['steps'][] = $name;
		if ( count( $GLOBALS['steps'] ) === $GLOBALS['stop_at'] ) {
			throw new RuntimeException( 'PHP stopped' );
		}
	}
	function rocket_clean_domain() {
		step( 'pages' );
	}
}

/** Posts and options as the checks ask for them. */
class Site_Db extends Fake_Db {
	public $all   = array(); // Published posts: id => type, title, content.
	public $table = array();
	public function get_results( $q = null ) {
		$sql  = is_array( $q ) ? $q[0] : $q;
		$args = is_array( $q ) ? $q[1] : array();
		$out  = array();
		if ( false !== strpos( $sql, 'AS size' ) ) {
			foreach ( false !== strpos( $sql, 'FROM wp_options' ) ? $this->table : array() as $id => $row ) {
				if ( $id > $args[1] && $id <= $args[2] ) {
					$out[] = (object) array( 'id' => $id, 'name' => $row[0], 'size' => strlen( $row[1] ), 'text' => substr( $row[1], 0, $args[0] ) );
				}
			}
			return $out;
		}
		foreach ( $this->all as $id => $p ) {
			$in = preg_match( '~post_type IN \(([^)]*)\)~', $sql, $m ) ? false !== strpos( $m[1], "'$p[0]'" ) : true;
			if ( $in && ( false === strpos( $sql, 'ID > %d' ) || $id > $args[0] ) ) {
				$out[] = (object) array( 'ID' => $id, 'post_type' => $p[0], 'post_title' => $p[1], 'post_content' => $p[2] );
			}
		}
		$max = preg_match( '~LIMIT (\d+)~', $sql, $m ) ? (int) $m[1] : 1000;
		return array_slice( $out, 0, $max );
	}
	public function get_var( $q ) {
		if ( is_array( $q ) && false !== strpos( $q[0], 'MAX( id )' ) ) {
			$ids = false !== strpos( $q[0], 'FROM wp_options' ) ? array_filter( array_keys( $this->table ), static function ( $id ) use ( $q ) {
				return $id > $q[1][0];
			} ) : array();
			return $ids ? max( $ids ) : null;
		}
		if ( is_array( $q ) && false !== strpos( $q[0], 'SUBSTRING' ) ) {
			return substr( $this->table[ $q[1][2] ][1], $q[1][0] - 1, $q[1][1] );
		}
		if ( is_array( $q ) && preg_match( '~SELECT option_value FROM \S+ WHERE option_id~', $q[0] ) ) {
			return $this->table[ $q[1][0] ][1];
		}
		if ( is_array( $q ) && false !== strpos( $q[0], 'SELECT COUNT(*) FROM wp_posts' ) ) {
			$n = 0;
			foreach ( $this->get_results( $q[0] ) as $p ) {
				$n += false !== strpos( $p->post_content, trim( stripslashes( $q[1][0] ), '%' ) ) ? 1 : 0;
			}
			return $n;
		}
		return parent::get_var( $q );
	}
	public function get_col( $q ) {
		return array();
	}
}

group( 'site: update cache of paid plugins', static function () {
	$c     = 'GuardNgin_Check_Hacked';
	$own   = array( 'example.com' );
	$name  = md5( 'a paid plugin' );
	$long  = base64_encode( str_repeat( '1735600000:' . md5( 'k' ) . ':12:', 8 ) ); // Letters and numbers, as in a real link.
	$cache = static function ( $value, $more = array() ) {
		return serialize( array( 'timeout' => 1735600000, 'value' => $value ) + $more );
	};
	$json  = static function ( $more = array() ) use ( $long ) {
		return json_encode( $more + array( 'new_version' => '3.1', 'slug' => 'a-paid-plugin', 'package' => 'https://shop.example.net/edd-sl/package_download/' . $long, 'download_link' => 'https://shop.example.net/edd-sl/package_download/' . $long ) );
	};
	$is    = static function ( $name, $value ) use ( $c, $own ) {
		return finds_site( $c::judge_option( $name, $value, $own ) );
	};
	same( 'edd: the answer with its download link', '', $is( $name, $cache( $json() ) ) );
	same( 'edd: no answer', '', $is( $name, $cache( 'false' ) ) );
	$ev = 'ev' . 'al(base64_' . "decode('eA=='))";
	foreach ( array(
		'another name'       => array( 'a8f3k2x9q1', $cache( $json() ) ),
		'one more field'     => array( $name, $cache( $json(), array( 'x' => 1 ) ) ),
		'timeout is text'    => array( $name, serialize( array( 'timeout' => 'x', 'value' => $json() ) ) ),
		'no version'         => array( $name, $cache( json_encode( array( 'slug' => 'x', 'package' => 'https://shop.example.net/' . $long . $long ) ) ) ),
		'no slug'            => array( $name, $cache( json_encode( array( 'new_version' => '1', 'package' => 'https://shop.example.net/x' ) ) ) ),
		'something else'     => array( $name, 'x' ),
		'endless address'    => array( $name, $cache( $json( array( 'x' => 'https://shop.example.net/' . str_repeat( $long, 9 ) ) ) ) ),
		'coded piece'        => array( $name, $cache( $json( array( 'x' => $long . $long . $long ) ) ) ),
		'code'               => array( $name, $cache( $json( array( 'x' => $ev ) ) ) ),
		'no array'           => array( $name, $long ),
		'broken'             => array( $name, substr( $cache( $json() ), 0, -9 ) ),
	) as $what => $one ) {
		same( "edd: still a point, $what", true, '' !== $is( $one[0], $one[1] ) );
	}
	same( 'edd: PHP in it', true, '' !== $is( $name, $cache( $json( array( 'x' => '<?' . 'php echo 1;' ) ) ) ) );

	// A long one comes in pieces.
	$db              = new Site_Db();
	$GLOBALS['wpdb'] = $db;
	$run             = static function ( $value ) use ( $db, $name ) {
		$db->table = array( 5 => array( $name, $value ) );
		$job       = new GuardNgin_Job();
		$job->data = array( 'about' => 'Example' );
		return array_column( GuardNgin_Check_Hacked::database( $job ), 'status', 'id' )['security-odd-options'];
	};
	$changes = array( 'sections' => str_repeat( '<li>Fix for the slider</li>', 14000 ) );
	same( 'edd: a long one', 'ok', $run( $cache( $json( $changes ) ) ) );
	same( 'edd: too long to look at', 'ask', $run( $cache( $json( array( 'sections' => str_repeat( '<li>Fix for the slider</li>', 140000 ) ) ) ) ) );
	same( 'edd: a long one with a coded piece', 'ask', $run( $cache( $json( array( 'z' => str_repeat( $long, 1200 ) ) ) ) ) );
} );

/**
 * What judge_option() found.
 *
 * @param array $r Result.
 * @return string
 */
function finds_site( $r ) {
	return implode( ' ', array_keys( array_filter( array( 'code' => $r['code'], 'odd' => $r['odd'], 'spam' => $r['spam'], 'script' => $r['script'] ) ) ) );
}

group( 'site: posts of a plugin that is gone', static function () {
	$db                 = new Site_Db();
	$GLOBALS['wpdb']    = $db;
	$GLOBALS['uploads'] = WP_CONTENT_DIR . '/uploads';
	$GLOBALS['types']   = array( 'post' => true, 'page' => true, 'attachment' => true, 'et_layout' => false, 'secret' => false );
	$img                = static function ( $n ) {
		return '<img src="https://www.example.com/wp-content/uploads/' . $n . '.jpg">';
	};
	for ( $i = 1; $i < 70; $i++ ) {
		$db->all[ $i ] = array( 'product', "Test product $i", $img( "p$i" ) . '[wpforms id="1"]' );
	}
	$db->all[80] = array( 'et_layout', 'Test layout', $img( 'l' ) );
	$in          = static function () {
		return GuardNgin_Check_Content::in_pages( new GuardNgin_Job() )[0];
	};
	same( 'gone type: no missing pictures', 'ok', $in()['status'] );
	$db->all[90] = array( 'page', 'Our work', $img( 'x' ) );
	same( 'gone type: a page still counts', array( 'Pages that show a missing file: 1', 'x.jpg (Our work)' ), array( $in()['title'], $in()['detail'] ) );
	$GLOBALS['types']['product'] = true;
	same( 'gone type: the shop is back', 'Pages that show a missing file: 70', $in()['title'] );
	unset( $GLOBALS['types']['product'] );

	same( 'gone type: no test pages', 'ok', GuardNgin_Check_Content::tests()[0]['status'] );
	for ( $i = 100; $i < 250; $i++ ) {
		$db->all[ $i ] = array( 'product', 'Test product', '' );
	}
	$db->all[300] = array( 'page', 'Test page', '' );
	same( 'gone type: they do not hide a real test page', 'Test pages that visitors can see: 1', GuardNgin_Check_Content::tests()[0]['title'] );
	same( 'gone type: forms of others', 'forms-none', GuardNgin_Check_Forms::others()[0]['id'] );
	$db->all[301] = array( 'page', 'Contact', '[wpforms id="1"]' );
	same( 'gone type: a form on a page', 'WPForms: not tested yet by GuardNgin (1)', GuardNgin_Check_Forms::others()[0]['title'] );
	// Public, but without an address of its own: every address of it answers 404.
	$GLOBALS['types'] = array( 'post' => true, 'page' => true, 'attachment' => true, 'slide' => false );
	same( 'gone type: the pages to open', array( 'post', 'page' ), GuardNgin_Tools::seen_types( true ) );
	unset( $GLOBALS['types'] );
} );
