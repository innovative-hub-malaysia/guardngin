<?php
/**
 * Tests of what the review of 1.3 and a trial on a real WordPress found.
 *
 * @package GuardNgin
 */

require_once __DIR__ . '/rocket.php';

group( 'trial: what hides behind an update cache', static function () {
	$c     = 'GuardNgin_Check_Hacked';
	$name  = md5( 'a paid plugin' );
	$bytes = '';
	for ( $i = 0; $i < 2600; $i++ ) {
		$bytes .= md5( "payload $i", true );
	}
	$code  = base64_encode( $bytes ); // 55 KB.
	$link  = 'https://shop.example.net/edd-sl/package_download/' . substr( $code, 0, 400 );
	$cache = static function ( $more = array(), $other = array(), $value = null ) use ( $link ) {
		$json = json_encode( $more + array( 'new_version' => '3.1', 'slug' => 'a-paid-plugin', 'package' => $link, 'download_link' => $link, 'sections' => array( 'changelog' => '<p>Fix</p>' ) ) );
		return serialize( array( 'timeout' => 1735600000, 'value' => func_num_args() > 2 ? $value : $json ) + $other );
	};
	$odd   = static function ( $value ) use ( $c, $name ) {
		return $c::judge_option( $name, $value, array( 'example.com' ) )['odd'];
	};
	$list  = static function ( $size, $before, $after ) use ( $code ) {
		return implode( $after, array_map( static function ( $p ) use ( $before ) {
			return $before . $p;
		}, str_split( $code, $size ) ) );
	};
	$gif   = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
	$png   = 'data:image/png;base64,' . base64_encode( "\x89PNG\r\n\x1a\n" . $bytes );
	$rows  = "\n" . str_repeat( '=', 260 ) . "\n";
	foreach ( array(
		'as it is'                   => $cache(),
		'value null'                 => $cache( array(), array(), null ),
		'value empty'                => $cache( array(), array(), '' ),
		'value false'                => $cache( array(), array(), false ),
		'a third key'                => $cache( array(), array( 'checked' => 1735600000, 'beta' => 'no' ) ),
		'pictures in the changelog'  => $cache( array( 'sections' => array( 'changelog' => "<img src=\"$gif\"><img src='$png'>" ) ) ),
		'ordinary changelog'         => $cache( array( 'icons' => array( '1x' => 'https://shop.example.net/wp-content/uploads/edd/2024/01/icon-of-the-plugin-128x128.png?rev=2818463' ), 'sections' => array( 'changelog' => str_repeat( '<a href="https://shop.example.net/docs/how-to-use-the-new-WooCommerce-blocks-2/">WC_Product_Variable_Data_Store_CPT, woocommerce_rest_prepare_product_object, getElementsByClassName</a> ', 40 ) . $rows . sha1( 'x' ) ) ) ),
	) as $what => $value ) {
		same( "cache, honest: $what", false, $odd( $value ) );
	}
	foreach ( array(
		'80 KB in addresses'         => $cache( array( 'sections' => array( 'changelog' => $list( 1900, 'https://x.example.net/', ' ' ) ) ) ),
		'pieces of 150'              => $cache( array( 'sections' => array( 'changelog' => $list( 150, '', ' ' ) ) ) ),
		'pieces of 40 in a list'     => $cache( array( 'banners' => str_split( substr( $code, 0, 2000 ), 40 ) ) ),
		'pieces in the names'        => $cache( array( 'banners' => array_fill_keys( str_split( substr( $code, 0, 2000 ), 40 ), 1 ) ) ),
		'coded homepage'             => $cache( array( 'homepage' => $link ) ),
		'many packages, deeper'      => $cache( array( 'banners' => array( array( 'package' => $link ), array( 'package' => $link ) ) ) ),
		'a long package'             => $cache( array( 'package' => 'https://shop.example.net/' . substr( $code, 0, 5000 ) ) ),
		'two addresses in a package' => $cache( array( 'package' => $link . ' ' . $link ) ),
		'script of another host'     => $cache( array( 'sections' => array( 'changelog' => '<script src="https://x.example.net/a.js"></script>' ) ) ),
		'script in a picture tag'    => $cache( array( 'sections' => array( 'changelog' => '<img src="x" onerror="go()">' ) ) ),
		'a picture that is none'     => $cache( array( 'sections' => array( 'changelog' => 'data:image/png;base64,' . $code ) ) ),
		'code in a real picture'     => $cache( array( 'sections' => array( 'changelog' => 'data:image/gif;base64,' . base64_encode( 'GIF89a <?php echo 1; ' . $bytes ) ) ) ),
		'code in the third key'      => $cache( array(), array( 'x' => array( substr( $code, 0, 900 ) ) ) ),
		'value is a number'          => $cache( array(), array(), 5 ),
	) as $what => $value ) {
		same( "cache, still a point: $what", true, $odd( $value ) );
	}
} );
