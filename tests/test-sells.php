<?php
/**
 * Lane sells: is this website a shop, or only a catalog? With a small WooCommerce that knows what GuardNgin asks for.
 *
 * $GLOBALS['woo']: orders (id => status, created, via), pay (name => yes or no), pages (cart, checkout, myaccount => id),
 * products (id => price, stock, status, password), html (id => what a visitor gets: text, a code, or both), broken (the database refuses this
 * kind of question), slow (every question takes all the time of a request).
 * GN_SELLS in the environment: readonly = nothing may be written, off = WooCommerce is on and did not start.
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'law' ) as $gn_file ) {
	require_once $gn_file;
}

require_once GUARDNGIN_DIR . 'includes/class-guardngin-law-page.php';

if ( ! function_exists( 'get_post_status' ) ) { // Or the one of test-proofs.php, with the same list.
	function get_post_status( $id ) {
		return isset( $GLOBALS['proofs_pages'][ $id ] ) ? 'publish' : 'draft';
	}
}

/** As in WooCommerce: an error of the database is no error of the function, only an empty list. */
function sells_broken( $what ) {
	$is = in_array( $what, isset( $GLOBALS['woo']['broken'] ) ? $GLOBALS['woo']['broken'] : array(), true );
	if ( $is ) {
		$GLOBALS['EZSQL_ERROR'][] = array( 'query' => 'SELECT id FROM wp_wc_orders', 'error_str' => "Table 'x.wp_wc_orders' doesn't exist" );
	}
	return $is;
}
if ( 'off' !== getenv( 'GN_SELLS' ) ) { // Without these WooCommerce has not started.
	function wc_get_is_paid_statuses() {
		return array( 'processing', 'completed' );
	}
	/** With one of a plugin for quotes, and the cart that is only at the checkout. */
	function wc_get_order_statuses() {
		return array_fill_keys( array( 'wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed', 'wc-cancelled', 'wc-refunded', 'wc-failed', 'wc-checkout-draft', 'wc-quote-sent' ), 'x' );
	}
	function wc_get_orders( $a ) {
		$GLOBALS['woo']['asked'][] = $a;
		sells_slow( 'orders' );
		if ( sells_broken( 'orders' ) ) {
			return array();
		}
		$out = array();
		foreach ( isset( $GLOBALS['woo']['orders'] ) ? $GLOBALS['woo']['orders'] : array() as $id => $o ) {
			$fits = ( empty( $a['status'] ) || in_array( $o[0], $a['status'], true ) )
				&& ( ! isset( $a['date_created'] ) || $o[1] > (int) substr( $a['date_created'], 1 ) )
				&& ( ! isset( $a['created_via'] ) || $o[2] === $a['created_via'] )
				&& ( ! isset( $a['post__in'] ) || in_array( $id, $a['post__in'], true ) );
			if ( $fits ) {
				$out[ $id ] = $o[1];
			}
		}
		arsort( $out );
		return array_slice( array_keys( $out ), 0, $a['limit'] );
	}
	function wc_get_order( $id ) {
		return isset( $GLOBALS['woo']['orders'][ $id ] ) ? new WC_Order( $GLOBALS['woo']['orders'][ $id ][1] ) : false;
	}
	function wc_get_page_id( $name ) {
		if ( ! empty( $GLOBALS['woo']['lost'] ) ) {
			throw new Error( 'Another plugin stopped' );
		}
		return empty( $GLOBALS['woo']['pages'][ $name ] ) ? -1 : $GLOBALS['woo']['pages'][ $name ];
	}
	function WC() {
		sells_slow( 'pay' );
		return new Sells_Woo();
	}
}
/** A question that takes all the time of a request. */
function sells_slow( $what ) {
	if ( ! empty( $GLOBALS['woo']['slow'] ) ) {
		$GLOBALS['woo']['slow'][] = $what;
		GuardNgin_Job::clock( 0 );
	}
}
/** The object of WooCommerce. */
class Sells_Woo {
	public function payment_gateways() {
		if ( ! empty( $GLOBALS['woo']['dies'] ) ) {
			throw new Error( 'A payment plugin stopped' );
		}
		$out = array();
		foreach ( isset( $GLOBALS['woo']['pay'] ) ? $GLOBALS['woo']['pay'] : array() as $name => $on ) {
			$out[ $name ] = (object) array( 'id' => $name, 'enabled' => $on );
		}
		return new Sells_Ways( $out );
	}
}
/** Its payment methods. */
class Sells_Ways {
	private $all;
	public function __construct( $all ) {
		$this->all = $all;
	}
	public function payment_gateways() {
		return $this->all;
	}
}
if ( ! class_exists( 'WC_Order', false ) ) {
	class WC_Order {
		private $is;
		public function __construct( $created, $via = 'checkout', $type = 'shop_order' ) {
			$this->is = array( $created, $via, $type );
		}
		public function get_created_via() {
			return $this->is[1];
		}
		public function get_type() {
			return $this->is[2];
		}
		public function get_date_created() {
			return $this->is[0] ? new DateTime( '@' . $this->is[0] ) : null;
		}
	}
}

/** Products in the database. It leaves out only what the question leaves out. The real questions run in a trial with WooCommerce. */
class Sells_Db extends Fake_Db {
	public $ready = true;
	private function products( $q ) {
		$GLOBALS['woo']['sql'][] = $q;
		sells_slow( 'products' );
		if ( sells_broken( 'products' ) ) {
			return array();
		}
		$out = array();
		foreach ( isset( $GLOBALS['woo']['products'] ) ? $GLOBALS['woo']['products'] : array() as $id => $p ) {
			$p += array( '', 'instock', 'publish', '' );
			$is = ( 'publish' === $p[2] || ! strpos( $q, "post_status = 'publish'" ) ) && ( '' === $p[3] || ! strpos( $q, "post_password = '' ORDER" ) )
				&& ( '' !== $p[0] || ! strpos( $q, "meta_value <> ''" ) ) && ( $p[0] > 0 || ! strpos( $q, 'meta_value > 0' ) ) && ( 'outofstock' !== $p[1] || ! strpos( $q, 'outofstock' ) );
			if ( $is ) {
				$out[] = '' !== $p[3] && strpos( $q, 'IF( p.post_password' ) ? -1 : $id;
			}
		}
		rsort( $out );
		return array_slice( array_map( 'strval', $out ), 0, (int) substr( strrchr( $q, ' ' ), 1 ) );
	}
	public function get_col( $q ) {
		return is_string( $q ) && false !== strpos( $q, "'product'" ) ? $this->products( $q ) : parent::get_col( $q );
	}
	public function get_var( $q ) {
		return is_string( $q ) && false !== strpos( $q, "'product'" ) ? current( $this->products( $q ) ) : parent::get_var( $q );
	}
	public function get_results( $q = null ) {
		if ( ! is_string( $q ) || ! preg_match( "~WHERE post_id IN \(([\d,]+)\) AND meta_key IN \('_price', '_stock_status'\)$~", $q, $m ) ) {
			return parent::get_results( $q );
		}
		$GLOBALS['woo']['sql'][] = $q;
		$out                     = array();
		foreach ( explode( ',', $m[1] ) as $id ) {
			$p     = $GLOBALS['woo']['products'][ (int) $id ] + array( '', 'instock' );
			$out[] = (object) array( 'post_id' => $id, 'meta_key' => '_stock_status', 'meta_value' => $p[1] );
			$out[] = (object) array( 'post_id' => $id, 'meta_key' => '_price', 'meta_value' => $p[0] );
		}
		return $out;
	}
}

/** What a visitor gets for a product. */
function sells_page( $id, $button = true, $more = '' ) {
	return '<html><head><script>var x = ".single_add_to_cart_button";</script></head><body class="product-template-default single single-product postid-' . $id . '">' . $more . '<h1>Tea</h1>' . ( $button ? '<form class="cart"><button name="add-to-cart" value="' . $id . '" class="single_add_to_cart_button button alt">Add</button></form>' : '<p>Ask for a price.</p>' ) . '</body></html>';
}

/** A website with WooCommerce. */
function sells_site( $woo = array(), $options = array() ) {
	$GLOBALS['woo']         = $woo + array( 'orders' => array(), 'pay' => array( 'bacs' => 'no', 'cod' => 'no' ), 'pages' => array(), 'products' => array( 7 => array( '', 'instock' ) ), 'html' => array() );
	$GLOBALS['options']     = $options + array( 'active_plugins' => array( 'woocommerce/woocommerce.php' ), 'home' => 'https://www.example.com' );
	$GLOBALS['wpdb']        = new Sells_Db();
	$GLOBALS['EZSQL_ERROR'] = array();
	$GLOBALS['links']       = null;
	$GLOBALS['proofs_pages'] = array_fill( 1, 99, 'A page' ); // All others are drafts.
	$GLOBALS['stub_user']   = array( 'id' => 5, 'caps' => array( 'manage_options', 'activate_plugins' ) );
	$GLOBALS['server']      = static function ( $url ) {
		$id = preg_match( '~\?p=(\d+)$~', $url, $m ) ? (int) $m[1] : 0;
		$is = isset( $GLOBALS['woo']['html'][ $id ] ) ? $GLOBALS['woo']['html'][ $id ] : 404;
		$is = is_array( $is ) ? $is : array( is_int( $is ) ? $is : 200, is_int( $is ) ? 'x' : $is );
		return 0 === $is[0] ? new WP_Error( 'x', 'cURL error 28: Operation timed out' ) : array( 'code' => $is[0], 'headers' => array(), 'body' => $is[1] );
	};
	GuardNgin_Job::clock( null );
}

/** One night: what the step says. */
function sells_night() {
	$GLOBALS['asked']        = array();
	$GLOBALS['woo']['asked'] = array();
	$GLOBALS['woo']['sql']   = array();
	for ( $n = 0, $items = null, $job = new GuardNgin_Job(); null === $items && $n < 20; $n++ ) {
		$items = GuardNgin_Runner::step( 'settings', 'sells', $job );
	}
	return array_column( (array) $items, null, 'id' );
}
function sells_is( $i ) {
	return isset( $i['settings-sells'] ) ? array( GuardNgin_Sells::kind(), $i['settings-sells']['status'], $i['settings-sells']['title'] ) : array( GuardNgin_Sells::kind() );
}
function sells_later( $days ) {
	$s = $GLOBALS['options']['guardngin_sells'];
	foreach ( array( 'time', 'order', 'said', 'looked', 'blind' ) as $k ) {
		$s[ $k ] = $s[ $k ] ? $s[ $k ] - $days * DAY_IN_SECONDS : 0;
	}
	$GLOBALS['options']['guardngin_sells'] = $s;
}

if ( 'readonly' === getenv( 'GN_SELLS' ) ) {
	// As tests/readonly-run.php: on a website without GuardNgin nothing may be written.
	define( 'GUARDNGIN_READONLY', true );
	unset( $GLOBALS['template'] ); // Another part can leave Divi behind, and then the header is looked at too.
group( 'sells: a check that may not write', static function () {
		foreach ( array( 'catalog' => array(), 'shop' => array( 'answer' => 'no', 'time' => 5 ) ) as $name => $was ) {
			sells_site( array( 'orders' => 'shop' === $name ? array( 31 => array( 'completed', time(), 'checkout' ) ) : array() ), array( 'guardngin_sells' => $was ) );
			$before = $GLOBALS['options'];
			$i      = sells_night();
			same( "$name: it says what it sees", array( 'catalog' === $name ? 'This website only shows products' : 'Can people buy on this website?', $before ), array( $i['settings-sells']['title'], $GLOBALS['options'] ) );
		}
	} );
	return;
}

if ( 'off' === getenv( 'GN_SELLS' ) ) {
	// The line in the list of plugins is there, and WooCommerce did not start: its folder is away, or it does not like this PHP.
	group( 'sells: WooCommerce did not start', static function () {
		sells_site();
		foreach ( array( 'the first night', 'after three nights', 'after a month' ) as $n => $name ) {
			$n && sells_later( 2 === $n ? 30 : 3 );
			$i = sells_night();
			same( $name, array( array( 'settings-sells' ), array( 'unknown', 'info', 'Can people buy on this website? GuardNgin could not look' ), 'try', 1, true ), array( array_keys( $i ), sells_is( $i ), isset( $i['settings-sells']['unknown'] ) ? $i['settings-sells']['unknown'] : '', preg_match( '~^WooCommerce is on in the list of plugins, but it did not start\.~', $i['settings-sells']['detail'] ), GuardNgin_Sells::is_shop() ) );
		}
		GuardNgin_Fixes::apply( 'sells-no' );
		same( 'what a person said stays', array( 'catalog', 'info', 'This website only shows products' ), sells_is( sells_night() ) );
	} );
	return;
}

const SELLS_ASK  = 'Can people buy on this website?';
const SELLS_YES  = array( 'shop', 'ok', 'People can buy on this website' );
const SELLS_NO   = array( 'catalog', 'info', 'This website only shows products' );
const SELLS_OPEN = array( 'unknown', 'ask', SELLS_ASK );
const SELLS_TRY  = array( 'unknown', 'info', 'Can people buy on this website? GuardNgin could not look' );

group( 'sells: the three kinds', static function () {
	$GLOBALS['options'] = array( 'active_plugins' => array( 'akismet/akismet.php' ) );
	same( 'no WooCommerce: no shop, and not a word about it', array( '', false, array() ), array( GuardNgin_Sells::kind(), GuardNgin_Sells::is_shop(), sells_night() ) );
	sells_site();
	same( 'nobody has looked yet: unknown, and that counts as a shop', array( 'unknown', true ), array( GuardNgin_Sells::kind(), GuardNgin_Sells::is_shop() ) );
	$GLOBALS['options']['guardngin_sells'] = 'broken';
	same( 'a broken option', 'unknown', GuardNgin_Sells::kind() );
	$GLOBALS['options']['guardngin_sells'] = array( 'seen' => 'catalog', 'looked' => time() - 9 * DAY_IN_SECONDS );
	same( 'seen 9 days ago says nothing any more', array( 'unknown', true ), array( GuardNgin_Sells::kind(), GuardNgin_Sells::is_shop() ) );
	$GLOBALS['options']['guardngin_sells']['looked'] = time() - 7 * DAY_IN_SECONDS;
	same( 'seen 7 days ago counts', array( 'catalog', false ), array( GuardNgin_Sells::kind(), GuardNgin_Sells::is_shop() ) );
	$GLOBALS['options']['active_plugins'] = array();
	same( 'WooCommerce is switched off', array( '', false, array() ), array( GuardNgin_Sells::kind(), GuardNgin_Sells::is_shop(), sells_night() ) );
	$GLOBALS['stub_multisite'] = array( 1 );
	$GLOBALS['site_options']   = array( 'active_sitewide_plugins' => array( 'woocommerce/woocommerce.php' => 1 ) );
	same( 'on for a whole network', 'catalog', GuardNgin_Sells::kind() );
	$GLOBALS['stub_multisite'] = false;
	same( 'rhythm: every night', array( 'daily', 'weekly' ), array( GuardNgin_Runner::rhythm( 'settings', 'sells' ), GuardNgin_Runner::rhythm( 'settings', 'run' ) ) );
	$all = implode( ' ', GuardNgin_Runner::parts( 'daily' ) );
	same( 'and only this step of the settings', 1, preg_match( '~(?:^| )settings:sells(?: |$)~', $all ) );
	same( 'before the check that needs the answer', true, array_search( 'settings', array_keys( GuardNgin_Runner::modules() ), true ) < array_search( 'law', array_keys( GuardNgin_Runner::modules() ), true ) );
} );

group( 'sells: what the signs say', static function () {
	$no = array( 'sold' => false, 'came' => false, 'ever' => false, 'pay' => 0, 'price' => false, 'all' => 3, 'checkout' => true, 'soon' => false, 'todo' => array(), 'buy' => false, 'open' => 0, 'shut' => 0 );
	$is = static function ( $d ) use ( $no ) {
		return GuardNgin_Sells::judge( $d + $no );
	};
	$sold = array( 'sold' => true, 'came' => null, 'ever' => null, 'pay' => null, 'price' => null, 'all' => null, 'checkout' => null );
	$here = array( 'pay' => 2, 'price' => true, 'ever' => true, 'open' => 1, 'buy' => true );
	$none = array( 'open' => 3 );
	foreach ( array(
		'a paid order'                                          => array( 'shop', $sold ),
		'payment, checkout and a button'                        => array( 'shop', $here ),
		'the same without a public checkout'                    => array( 'unknown', array( 'checkout' => false ) + $here ),
		'the same without a button'                             => array( 'unknown', array( 'buy' => false ) + $here ),
		'no payment and no price'                               => array( 'catalog', array() ),
		'the same with old orders'                              => array( 'catalog', array( 'ever' => true ) ),
		'the same, and a customer has ordered'                  => array( 'unknown', array( 'ever' => true, 'came' => true ) ),
		'a customer has ordered, and there is a button'         => array( 'shop', array( 'came' => true ) + $here ),
		'nobody knows about orders that wait'                   => array( 'unknown', array( 'came' => null ) ),
		'no payment, prices, never an order, no button'         => array( 'catalog', array( 'price' => true ) + $none ),
		'payment, no price, never an order, no button'          => array( 'catalog', array( 'pay' => 1 ) + $none ),
		'payment and prices, never an order, no button'         => array( 'unknown', array( 'pay' => 1, 'price' => true ) + $none ),
		'no payment, prices, old orders, no button'             => array( 'unknown', array( 'price' => true, 'ever' => true ) + $none ),
		'no payment, prices, never an order, but a button'      => array( 'unknown', array( 'price' => true, 'buy' => true ) + $none ),
		'no payment, prices, never an order, nobody looked'     => array( 'unknown', array( 'price' => true ) ),
		'one of three products did not open'                    => array( 'unknown', array( 'price' => true, 'open' => 2, 'shut' => 1 ) ),
		'one is still to open'                                  => array( 'unknown', array( 'price' => true, 'open' => 2, 'todo' => array( 7 ) ) ),
		'no product at all'                                     => array( 'unknown', array( 'all' => 0 ) ),
		'nobody knows about paid orders'                        => array( 'unknown', array( 'sold' => null ) ),
		'nobody knows about orders'                             => array( 'unknown', array( 'ever' => null ) ),
		'nobody knows about payment'                            => array( 'unknown', array( 'pay' => null ) ),
		'nobody knows about prices'                             => array( 'unknown', array( 'price' => null ) ),
		'nobody knows about products'                           => array( 'unknown', array( 'all' => null ) ),
	) as $name => list( $want, $d ) ) {
		same( "signs: $name", $want, $is( $d ) );
	}
} );

group( 'sells: a shop', static function () {
	$day = DAY_IN_SECONDS;
	sells_site( array( 'orders' => array( 31 => array( 'completed', time() - 300 * $day, 'checkout' ) ), 'pay' => array( 'cod' => 'yes' ), 'pages' => array( 'checkout' => 12 ), 'products' => array( 7 => array( '12.00', 'instock' ) ) ) );
	$i = sells_night();
	same( 'with orders', SELLS_YES, sells_is( $i ) );
	same( 'nothing else is said, and no page was opened', array( array( 'settings-sells' ), array() ), array( array_keys( $i ), $GLOBALS['asked'] ) );
	same( 'with orders: how it is counted', array( 2, array( 50 ), array( 'ids' ), array( 'shop_order' ) ), array( count( $GLOBALS['woo']['asked'] ), array_unique( array_column( $GLOBALS['woo']['asked'], 'limit' ) ), array_unique( array_column( $GLOBALS['woo']['asked'], 'return' ) ), array_unique( array_column( $GLOBALS['woo']['asked'], 'type' ) ) ) );
	same( 'what it saw', 'GuardNgin saw: a paid order in the last 12 months.', $i['settings-sells']['detail'] );
	same( 'what is saved: no number, no name, no address', array( 'seen', 'looked', 'blind', 'answer', 'time', 'order', 'said' ), array_keys( get_option( 'guardngin_sells' ) ) );

	foreach ( array( 'refunded' => 'shop', 'processing' => 'shop', 'on-hold' => 'unknown', 'pending' => 'unknown', 'quote-sent' => 'unknown', 'failed' => 'catalog', 'cancelled' => 'catalog', 'checkout-draft' => 'catalog' ) as $status => $want ) {
		sells_site( array( 'orders' => array( 31 => array( $status, time() - $day, 'store-api' ) ) ) );
		$i = sells_night();
		same( "an order that is $status, no payment method, no price", $want, GuardNgin_Sells::kind() );
		if ( 'unknown' === $want ) {
			same( "$status: the question, with the reason, and no page is opened", array( SELLS_OPEN, 1, array() ), array( sells_is( $i ), preg_match( '~GuardNgin saw: an order of a customer in the last 12 months, but no paid one, no payment method that is on, no product with a price\.$~', $i['settings-sells']['detail'] ), $GLOBALS['asked'] ) );
		}
	}
	sells_site( array( 'orders' => array( 31 => array( 'on-hold', time() - $day, 'checkout' ) ), 'products' => array() ) );
	same( 'an order that waits, and no product that visitors can see: the question as well', SELLS_OPEN, sells_is( sells_night() ) );
	foreach ( array( 'by hand' => array( 'on-hold', time() - $day, 'admin' ), 'older than 12 months' => array( 'on-hold', time() - 366 * $day, 'checkout' ) ) as $name => $order ) {
		sells_site( array( 'orders' => array( 31 => $order ) ) );
		sells_night();
		same( "an order that waits, $name: no sign", 'catalog', GuardNgin_Sells::kind() );
	}
	sells_site( array( 'orders' => array( 31 => array( 'completed', time() - 366 * $day, 'checkout' ) ) ) );
	sells_night();
	same( 'the last order is older than 12 months, no payment method, no price', 'catalog', GuardNgin_Sells::kind() );
	$hand = array();
	for ( $n = 0; $n < 60; $n++ ) {
		$hand[ 100 + $n ] = array( 'completed', time() - $day, 'admin' );
	}
	sells_site( array( 'orders' => $hand ) );
	sells_night();
	same( 'orders that somebody wrote by hand are no sign', 'catalog', GuardNgin_Sells::kind() );
	sells_site( array( 'orders' => array( 31 => array( 'completed', time() - 2 * $day, 'checkout' ) ) + array_slice( $hand, 0, 20, true ) ) );
	sells_night();
	same( 'one of a customer between them is', 'shop', GuardNgin_Sells::kind() );

	$new = array( 'pay' => array( 'bacs' => 'no', 'cod' => 'yes' ), 'pages' => array( 'checkout' => 12 ), 'products' => array( 7 => array( '12.00', 'instock' ), 8 => array( '9.00', 'instock' ), 9 => array( '5.00', 'outofstock' ) ), 'html' => array( 7 => sells_page( 7 ), 8 => sells_page( 8 ), 9 => sells_page( 9, false ) ) );
	sells_site( $new );
	$i = sells_night();
	same( 'a new shop without an order', SELLS_YES, sells_is( $i ) );
	same( 'one product is enough, and not the one that is sold out', array( 'https://www.example.com/?p=8' ), $GLOBALS['asked'] );
	same( 'what it saw there', 'GuardNgin saw: no order, a payment method that is on, products with a price, a button to buy.', $i['settings-sells']['detail'] );
	sells_site( array( 'products' => array( 7 => array( '12.00', 'instock' ), 8 => array( '0', 'instock' ) ) ) + $new );
	sells_night();
	same( 'one that costs something comes first', 'https://www.example.com/?p=7', $GLOBALS['asked'][0] );
	sells_site( array( 'html' => array( 7 => sells_page( 7 ), 8 => sells_page( 8, false ) ) ) + $new );
	sells_night();
	same( 'the button is on the second one', array( 'shop', 2 ), array( GuardNgin_Sells::kind(), count( $GLOBALS['asked'] ) ) );
	sells_site( array( 'orders' => array( 31 => array( 'on-hold', time() - $day, 'checkout' ) ) ) + $new );
	sells_night();
	same( 'an order that waits for the money does not stand in the way', 'shop', GuardNgin_Sells::kind() );
} );

group( 'sells: which products, and how many lines are read for it', static function () {
	$ids = static function ( $products, $max = 3, $priced = null ) {
		sells_site( array( 'products' => $products ) );
		$GLOBALS['woo']['sql'] = array();
		return GuardNgin_Sells::products( $max, $priced );
	};
	// 50,000 products without a price: every question that sorts all of them by hand reads 1.25 million lines.
	$free = static function () {
		return array( count( preg_grep( "~ JOIN .* ORDER BY ~", $GLOBALS['woo']['sql'] ) ), count( preg_grep( '~ JOIN ~', $GLOBALS['woo']['sql'] ) ) );
	};
	$many = array_fill( 1, 150, array( '', 'instock' ) );
	sells_site( array( 'products' => $many ) );
	sells_night();
	same( 'no price: one question about all products, and none that sorts them', array( 'catalog', array( 0, 1 ) ), array( GuardNgin_Sells::kind(), $free() ) );
	foreach ( array( 'every price is 0' => array( '0', 'instock' ), 'all are sold out' => array( '5', 'outofstock' ) ) as $name => $p ) {
		sells_site( array( 'products' => array_fill( 1, 150, $p ) ) );
		sells_night();
		same( "$name: the same", array( 0, 1 ), $free() );
	}
	same( 'no more than the newest are read', array( array( 150, 149, 148 ), 100, 1 ), array( $ids( array( 50 => array( '0', 'instock' ) ) + $many, 3, 0 ), count( explode( ',', preg_replace( '~^.* IN \(([\d,]+)\) .*$~', '$1', $GLOBALS['woo']['sql'][1] ) ) ), count( preg_grep( '~ LIMIT 100$~', $GLOBALS['woo']['sql'] ) ) ) );
	same( 'the only one with a price is an old one: first', array( 9, 150, 149 ), $ids( array( 9 => array( '5', 'instock' ) ) + $many ) );
	same( 'the same when its number is known: nobody asks again', array( array( 9 ), array( 0, 0 ) ), array( $ids( array( 9 => array( '5', 'instock' ) ) + $many, 1, 9 ), $free() ) );
	same( 'it has a password: not that one', array( 150, 149, 148 ), $ids( array( 9 => array( '5', 'instock', 'publish', 'secret' ) ) + $many ) );
	same( 'with a price before sold out, before without a price', array( 2, 3, 4 ), $ids( array( 2 => array( '5', 'instock' ), 3 => array( '5', 'outofstock' ), 4 => array( '', 'instock' ), 1 => array( '', 'instock' ) ) ) );
	same( 'not what visitors cannot see', array( 2 ), $ids( array( 2 => array( '5', 'instock' ), 3 => array( '5', 'instock', 'draft' ), 4 => array( '5', 'instock', 'private' ), 5 => array( '5', 'instock', 'publish', 'secret' ) ) ) );
	same( 'no product', array( array(), 1 ), array( $ids( array() ), count( $GLOBALS['woo']['sql'] ) ) );
	sells_site( array( 'products' => array( 7 => array( '', 'instock' ), 8 => array( '5', 'instock', 'draft' ) ) ) );
	same( 'the price of a draft is none', array( SELLS_NO, 1 ), array( sells_is( $i = sells_night() ), preg_match( '~no product with a price\.$~', $i['settings-sells']['detail'] ) ) );
	sells_site( array( 'products' => array( 7 => array( '', 'instock' ), 8 => array( '5', 'instock', 'publish', 'secret' ) ), 'html' => array( 7 => sells_page( 7 ) ) ) );
	same( 'the price behind a password is one', array( SELLS_OPEN, 1 ), array( sells_is( $i = sells_night() ), preg_match( '~products with a price~', $i['settings-sells']['detail'] ) ) );
} );

group( 'sells: a catalog', static function () {
	// The first real one: no payment method, no price, pages that do not exist.
	sells_site( array( 'products' => array( 7 => array( '', 'instock' ), 8 => array( '', 'instock' ) ) ) );
	$i = sells_night();
	same( 'without prices', SELLS_NO, sells_is( $i ) );
	same( 'no page was opened, and the missing pages are no fault', array( array(), array( 'settings-sells' ) ), array( $GLOBALS['asked'], array_keys( $i ) ) );
	same( 'with a button to change it', array( 'sells-yes', 1 ), array( $i['settings-sells']['fix'], preg_match( '~GuardNgin saw: no order, no payment method that is on, no product with a price\.$~', $i['settings-sells']['detail'] ) ) );

	$shown = array( 'products' => array( 7 => array( '12.00', 'instock' ), 8 => array( '9.00', 'instock' ), 9 => array( '5.00', 'instock' ), 10 => array( '5.00', 'instock' ) ), 'html' => array( 7 => sells_page( 7, false ), 8 => sells_page( 8, false ), 9 => sells_page( 9, false ), 10 => sells_page( 10, false ) ) );
	sells_site( $shown );
	$i = sells_night();
	same( 'by plugin: prices, no button, no payment method', SELLS_NO, sells_is( $i ) );
	same( 'three products are enough', array( 3, 1 ), array( count( $GLOBALS['asked'] ), substr_count( $i['settings-sells']['detail'], 'no button to buy on three products' ) ) );
	sells_site( array( 'pay' => array( 'cod' => 'yes' ), 'pages' => array( 'checkout' => 12 ) ) + $shown );
	$i = sells_night();
	same( 'a payment method is on and the button is hidden: a person says it', array( SELLS_OPEN, 'sells-yes', array( 'sells-no' ), 'you' ), array( sells_is( $i ), $i['settings-sells']['fix'], $i['settings-sells']['fixes'], $i['settings-sells']['who'] ) );
	same( 'and reads what was seen', 1, preg_match( '~GuardNgin saw: no order, a payment method that is on, products with a price, no button to buy on three products\.$~', $i['settings-sells']['detail'] ) );
	sells_site( array( 'orders' => array( 31 => array( 'completed', time() - 500 * DAY_IN_SECONDS, 'checkout' ) ) ) + $shown );
	same( 'orders of long ago and no payment method: asked, and no page is opened for it', array( SELLS_OPEN, array() ), array( sells_is( sells_night() ), $GLOBALS['asked'] ) );
	foreach ( array( 'cancelled', 'on-hold', 'failed', 'refunded' ) as $status ) {
		sells_site( array( 'orders' => array( 31 => array( $status, time() - 500 * DAY_IN_SECONDS, 'checkout' ) ) ) + $shown );
		same( "also when the only one was $status: somebody could order once", SELLS_OPEN, sells_is( sells_night() ) );
	}
	sells_site( array( 'products' => array() ) );
	same( 'no product at all: no question', array( 'unknown', 'info', 'WooCommerce is on, but this website has no products yet' ), sells_is( sells_night() ) );
	sells_site( array( 'pay' => array( 'cod' => 'yes' ), 'pages' => array( 'checkout' => 12 ) ) + $shown, array( 'woocommerce_coming_soon' => 'yes' ) );
	same( 'not open yet: no question, and no page is opened', array( array( 'unknown', 'info', 'The shop is not open yet' ), array() ), array( sells_is( sells_night() ), $GLOBALS['asked'] ) );
} );

group( 'sells: no answer is not "nothing"', static function () {
	sells_site( array( 'broken' => array( 'orders' ) ) );
	$i = sells_night();
	same( 'the database refuses the orders: no payment method and no price would have been a catalog', SELLS_TRY, sells_is( $i ) );
	same( 'it is tried again', array( 'try', array( 'settings-sells' ) ), array( $i['settings-sells']['unknown'], array_keys( $i ) ) );
	sells_later( 1 );
	same( 'the next night as well', SELLS_TRY, sells_is( sells_night() ) );
	sells_later( 1.1 );
	$i = sells_night();
	same( 'after two days it asks, and says what it could not look at', array( SELLS_OPEN, 1 ), array( sells_is( $i ), preg_match( '~GuardNgin saw: no payment method that is on, no product with a price\. GuardNgin could not look at: orders\.$~', $i['settings-sells']['detail'] ) ) );
	$GLOBALS['woo']['broken'] = array();
	same( 'the database answers again: no question any more', array( SELLS_NO, 0 ), array( sells_is( sells_night() ), get_option( 'guardngin_sells' )['blind'] ) );
	$GLOBALS['woo']['broken'] = array( 'orders' );
	same( 'what was seen yesterday does not count tonight', SELLS_TRY, sells_is( sells_night() ) );
	sells_site( array( 'broken' => array( 'orders' ), 'pay' => array( 'cod' => 'yes' ), 'pages' => array( 'checkout' => 12 ), 'products' => array( 7 => array( '12.00', 'instock' ) ), 'html' => array( 7 => sells_page( 7 ) ) ) );
	same( 'the same in a shop: no page is opened, another night', array( SELLS_TRY, array() ), array( sells_is( sells_night() ), $GLOBALS['asked'] ) );
	sells_site();
	$GLOBALS['wpdb']->ready = false;
	same( 'no connection to the database', SELLS_TRY, sells_is( sells_night() ) );
	sells_site();
	GuardNgin_Fixes::apply( 'sells-yes' );
	same( 'a shop without a checkout', array( 'settings-sells', 'settings-checkout' ), array_keys( sells_night() ) );
	$GLOBALS['woo']['lost'] = true;
	same( 'nobody says so when WooCommerce does not answer', array( 'settings-sells' ), array_keys( sells_night() ) );
	sells_site( array( 'broken' => array( 'products' ) ) );
	same( 'the database refuses the products', SELLS_TRY, sells_is( sells_night() ) );
	$GLOBALS['woo'] = array( 'broken' => array( 'products', 'orders' ), 'dies' => true, 'lost' => true ) + $GLOBALS['woo'];
	sells_later( 3 );
	same( 'nothing answers for three days: the question says that', array( SELLS_OPEN, 1 ), array( sells_is( $i = sells_night() ), preg_match( '~counts as a shop\. GuardNgin could not look at: orders, payment methods, products, checkout page\.$~', $i['settings-sells']['detail'] ) ) );
	sells_site( array( 'dies' => true ) );
	same( 'a payment plugin stops', SELLS_TRY, sells_is( sells_night() ) );

	$shop = array( 'pay' => array( 'cod' => 'yes' ), 'pages' => array( 'checkout' => 12 ), 'products' => array( 7 => array( '12.00', 'instock' ) ) );
	foreach ( array( 'no answer' => 0, '503' => 503, 'a 503 that looks like the product' => array( 503, sells_page( 7 ) ), 'not found' => 404, 'a login in its place' => '<html><body class="login">Password</body></html>' ) as $name => $html ) {
		sells_site( array( 'html' => array( 7 => $html ) ) + $shop );
		same( "the product does not open: $name", SELLS_TRY, sells_is( sells_night() ) );
	}
	same( 'and it is said what did not open', 1, preg_match( '~one product that did not open\.$~', sells_night()['settings-sells']['detail'] ) );
	// A request that has no time left goes on in the next one, also between two questions to the database.
	sells_site( array( 'slow' => array( 'x' ), 'products' => array( 7 => array( '1', 'instock' ), 8 => array( '1', 'instock' ) ), 'html' => array( 7 => sells_page( 7, false ), 8 => sells_page( 8, false ) ) ) );
	$job = new GuardNgin_Job();
	GuardNgin_Job::clock( 0 );
	same( 'no time left: later', array( null, array( 'x' ) ), array( GuardNgin_Runner::step( 'settings', 'sells', $job ), $GLOBALS['woo']['slow'] ) );
	$rounds = array();
	for ( $n = 0, $items = null; null === $items && $n < 20; $n++ ) {
		GuardNgin_Job::clock( null );
		$GLOBALS['woo']['slow'] = array( 'x' );
		$items                  = GuardNgin_Runner::step( 'settings', 'sells', $job );
		$rounds[]               = implode( ' ', array_unique( array_slice( $GLOBALS['woo']['slow'], 1 ) ) );
		$job->data              = json_decode( json_encode( $job->data ), true ); // The next request reads it from the database.
	}
	GuardNgin_Job::clock( null );
	same( 'every question that can take long gets a request of its own, and it goes on there', array( array( 'orders', 'orders', 'orders', 'pay', 'products', 'products', '' ), 'This website only shows products' ), array( $rounds, $items[0]['title'] ) );
} );

group( 'sells: the answer of a person', static function () {
	$shop = array( 'pay' => array( 'cod' => 'yes' ), 'pages' => array( 'checkout' => 12 ), 'products' => array( 7 => array( '12.00', 'instock' ) ), 'html' => array( 7 => sells_page( 7, false ) ) );
	sells_site( $shop );
	GuardNgin_Law::save( array( 'week' => array( 'n' => 3 ) ) );
	same( 'before', SELLS_OPEN, sells_is( sells_night() ) );
	$r = GuardNgin_Fixes::apply( 'sells-no' );
	same( 'No', array( true, 'catalog', false, array() ), array( $r['ok'], GuardNgin_Sells::kind(), GuardNgin_Sells::is_shop(), GuardNgin_Law::all()['week'] ) );
	$i = sells_night();
	same( 'the question is gone, and no page is opened for it', array( SELLS_NO, array() ), array( sells_is( $i ), $GLOBALS['asked'] ) );
	same( 'who said it, and a way back', array( 1, 'sells-yes' ), array( preg_match( '~^Somebody said on .+ that nobody can buy here\.~', $i['settings-sells']['detail'] ), $i['settings-sells']['fix'] ) );
	same( 'the same once more changes nothing', array( false, 'That is the answer already.' ), array_values( array_intersect_key( GuardNgin_Fixes::apply( 'sells-no' ), array( 'ok' => 1, 'message' => 1 ) ) ) );
	$event = GuardNgin_Events::all();
	same( 'in History', 1, count( array_filter( $event, static function ( $e ) {
		return 'This website only shows products' === $e['title'];
	} ) ) );
	$line = current( wp_list_filter( GuardNgin_Fixes::log(), array( 'fix' => 'sells-no', 'ok' => true ) ) );
	$r    = GuardNgin_Fixes::undo( $line['key'] );
	same( 'Undo', array( true, 'The answer is gone. GuardNgin looks by itself again.', 'unknown', SELLS_OPEN ), array( $r['ok'], $r['message'], GuardNgin_Sells::kind(), sells_is( sells_night() ) ) );

	GuardNgin_Fixes::apply( 'sells-no' );
	$no = current( array_reverse( wp_list_filter( GuardNgin_Fixes::log(), array( 'fix' => 'sells-no', 'ok' => true ) ) ) );
	$r  = GuardNgin_Fixes::apply( 'sells-yes' );
	same( 'changed to Yes', array( true, 'shop' ), array( $r['ok'], GuardNgin_Sells::kind() ) );
	same( 'the Undo of the answer before it does not work any more', array( false, 'The answer has changed since then. Nothing was put back.', 'shop' ), array_merge( array_values( GuardNgin_Fixes::undo( $no['key'] ) ), array( GuardNgin_Sells::kind() ) ) );
	$yes = current( wp_list_filter( GuardNgin_Fixes::log(), array( 'fix' => 'sells-yes', 'ok' => true ) ) );
	same( 'Undo of Yes', array( array( true, 'The answer before it is back.' ), 'catalog' ), array( array_values( GuardNgin_Fixes::undo( $yes['key'] ) ), GuardNgin_Sells::kind() ) );

	// "Yes" stays, whatever the signs say.
	sells_site( array( 'pages' => array( 'checkout' => 12 ) ) );
	GuardNgin_Fixes::apply( 'sells-yes' );
	sells_later( 400 );
	$i = sells_night();
	same( 'Yes is never changed by GuardNgin', array( SELLS_YES, 'sells-no', array( 'settings-sells' ) ), array( sells_is( $i ), $i['settings-sells']['fix'], array_keys( $i ) ) );
	$GLOBALS['options']['active_plugins'] = array();
	same( 'WooCommerce is off: nothing to answer', false, GuardNgin_Sells::answer( 'no' )['ok'] );

	sells_site( $shop );
	$GLOBALS['refuse'] = GuardNgin_Sells::OPTION;
	same( 'the database does not keep the answer', array( false, 'The database did not keep the answer.', 'unknown' ), array( GuardNgin_Sells::answer( 'no' )['ok'], GuardNgin_Sells::answer( 'no' )['message'], GuardNgin_Sells::kind() ) );
	unset( $GLOBALS['refuse'] );
	GuardNgin_Fixes::apply( 'sells-no' );
	$line              = current( array_reverse( wp_list_filter( GuardNgin_Fixes::log(), array( 'fix' => 'sells-no', 'ok' => true ) ) ) );
	$GLOBALS['refuse'] = GuardNgin_Sells::OPTION;
	same( 'nor the Undo', array( false, 'The database did not keep the change.', 'catalog' ), array_merge( array_values( GuardNgin_Fixes::undo( $line['key'] ) ), array( GuardNgin_Sells::kind() ) ) );
	unset( $GLOBALS['refuse'] );

	sells_site( $shop );
	$GLOBALS['stub_user'] = array( 'id' => 6, 'caps' => array( 'edit_posts' ) );
	same( 'somebody who may not do this', array( false, 'unknown' ), array( GuardNgin_Fixes::apply( 'sells-no' )['ok'], GuardNgin_Sells::kind() ) );
} );

group( 'sells: a paid order after "No"', static function () {
	$day = DAY_IN_SECONDS;
	$no  = static function () {
		sells_site( array( 'orders' => array( 31 => array( 'completed', time() - 20 * DAY_IN_SECONDS, 'checkout' ) ), 'pages' => array( 'checkout' => 12 ) ) );
		GuardNgin_Fixes::apply( 'sells-no' );
		sells_later( 10 );
		update_option( GuardNgin_Runner::RESULTS, array( 'settings' => array( 'time' => time(), 'items' => array_values( sells_night() ) ) ) );
	};
	$no();
	same( 'orders from before the answer do not count', 'catalog', GuardNgin_Sells::kind() );
	foreach ( array( 'an old order that is finished now' => new WC_Order( time() - 11 * $day ), 'one that somebody wrote by hand' => new WC_Order( time(), 'admin' ), 'a refund' => new WC_Order( time(), 'checkout', 'shop_order_refund' ), 'one without a date' => new WC_Order( 0 ), 'nothing' => null, 'another thing' => (object) array() ) as $name => $order ) {
		GuardNgin_Sells::paid( $order );
		same( "no reason: $name", 'catalog', GuardNgin_Sells::kind() );
	}
	$order = new WC_Order( time() - 2 * $day );
	GuardNgin_Law::save( array( 'week' => array( 'n' => 3 ) ) );
	GuardNgin_Sells::paid( $order );
	same( 'a shop at once, and the check of company details begins again', array( 'shop', true, array() ), array( GuardNgin_Sells::kind(), GuardNgin_Sells::is_shop(), GuardNgin_Law::all()['week'] ) );
	$i = array_column( GuardNgin_Runner::results()['settings']['items'], null, 'id' )['settings-sells'];
	same( 'the question is there at once', array( 'ask', SELLS_ASK, 'sells-yes', 'you', 1 ), array( $i['status'], $i['title'], $i['fix'], $i['who'], preg_match( '~^Somebody said on .+ that nobody can buy here\. After that a customer paid~', $i['detail'] ) ) );
	same( 'with the date of the order, not of today', 1, substr_count( $i['detail'], 'a paid order on ' . wp_date( 'j M Y', time() - 2 * $day ) . '.' ) );
	same( 'History', 1, count( array_filter( GuardNgin_Events::all(), static function ( $e ) {
		return 'A customer paid for an order, so this website counts as a shop again' === $e['title'];
	} ) ) );
	$before = get_option( 'guardngin_sells' );
	GuardNgin_Sells::paid( $order );
	same( 'the next order changes nothing', $before, get_option( 'guardngin_sells' ) );
	$i = sells_night();
	same( 'and it stays a question until somebody answers. Nobody looks for signs', array( array( 'shop', 'ask', SELLS_ASK ), array(), array( 'settings-sells' ) ), array( sells_is( $i ), $GLOBALS['woo']['asked'], array_keys( $i ) ) );
	$GLOBALS['woo']['pages'] = array();
	same( 'a shop needs a checkout', array( 'settings-sells', 'settings-checkout' ), array_keys( sells_night() ) );
	$line = current( wp_list_filter( GuardNgin_Fixes::log(), array( 'fix' => 'sells-no', 'ok' => true ) ) );
	same( 'the Undo of "No" is too late', false, GuardNgin_Fixes::undo( $line['key'] )['ok'] );
	GuardNgin_Fixes::apply( 'sells-no' );
	same( 'No once more: it was only a test', SELLS_NO, sells_is( sells_night() ) );
	GuardNgin_Sells::paid( new WC_Order( time() + 60 ) );
	GuardNgin_Fixes::apply( 'sells-yes' );
	same( 'and then Yes', SELLS_YES, sells_is( sells_night() ) );

	$no();
	$GLOBALS['woo']['orders'][32] = array( 'processing', time() - 3 * $day, 'rest-api' );
	same( 'an order that WooCommerce did not tell: seen at night', array( 'shop', 'ask', SELLS_ASK ), sells_is( $i = sells_night() ) );
	same( 'with its own date as well', 1, substr_count( $i['settings-sells']['detail'], 'a paid order on ' . wp_date( 'j M Y', time() - 3 * $day ) . '.' ) );
	foreach ( array( 'refunded', 'on-hold', 'pending', 'cancelled', 'quote-sent' ) as $status ) {
		$no();
		$GLOBALS['woo']['orders'][32] = array( $status, time() - $day, 'checkout' );
		same( "one that is $status: the answer stays", SELLS_NO, sells_is( sells_night() ) );
	}
	$no();
	$GLOBALS['woo']['orders'][32] = array( 'processing', time() - $day, 'admin' );
	same( 'one by hand: not', SELLS_NO, sells_is( sells_night() ) );
	$GLOBALS['woo']['orders'][32] = array( 'processing', time() - $day, 'checkout' );
	$GLOBALS['woo']['broken']     = array( 'orders' );
	same( 'the database does not answer: what the person said stays', SELLS_NO, sells_is( sells_night() ) );
	$main = file_get_contents( GUARDNGIN_DIR . 'guardngin.php' );
	same( 'guardngin.php listens to both, and loads nothing on other websites', array( 1, 1 ), array( preg_match( "~array\( 'processing', 'completed' \) as .guardngin_name~", $main ), preg_match( "~'no' === .said\['answer'\] \) \{\s+guardngin_load_checks\(\);~", $main ) ) );
} );

group( 'sells: pages of the shop', static function () {
	$paid = array( 'orders' => array( 31 => array( 'completed', time() - DAY_IN_SECONDS, 'checkout' ) ) );
	sells_site( $paid );
	$i = sells_night();
	same( 'a shop without a checkout', array( 'ask', 'you', 'The checkout page of the shop is missing' ), array( $i['settings-checkout']['status'], $i['settings-checkout']['who'], $i['settings-checkout']['title'] ) );
	sells_site( array( 'pages' => array( 'checkout' => 912 ) ) + $paid );
	$GLOBALS['law'] = array( 'get_post_status' => 'draft' ); // For the stub of test-law.php, which does not look at the number.
	same( 'with one that is a draft', array( 'settings-sells', 'settings-checkout' ), array_keys( sells_night() ) );
	unset( $GLOBALS['law'] );
	sells_site( array( 'pages' => array( 'checkout' => 12 ) ) + $paid );
	same( 'with one', array( 'settings-sells' ), array_keys( sells_night() ) );
	sells_site( array( 'pay' => array( 'cod' => 'yes' ), 'products' => array( 7 => array( '1', 'instock' ) ), 'html' => array( 7 => sells_page( 7 ) ) ) );
	same( 'nobody knows if it is a shop: only the question', array( SELLS_OPEN, array( 'settings-sells' ) ), array( sells_is( $i = sells_night() ), array_keys( $i ) ) );
	same( 'the reason', 1, preg_match( '~products with a price, no public checkout, a button to buy\.$~', $i['settings-sells']['detail'] ) );
	GuardNgin_Fixes::apply( 'sells-yes' );
	same( 'a person says it is one', array( 'settings-sells', 'settings-checkout' ), array_keys( sells_night() ) );

	$all = array( 'pages' => array( 'cart' => 11, 'checkout' => 12, 'myaccount' => 13 ) );
	sells_site( $all );
	$i = sells_night();
	same( 'a catalog with the pages of a shop', array( 'ask', 'team', 'Parts of a shop that are still there, although nobody can buy: 3' ), array( $i['settings-shop-parts']['status'], $i['settings-shop-parts']['who'], $i['settings-shop-parts']['title'] ) );
	same( 'which ones', 1, preg_match( '~^Pages that visitors can still open: Cart, Checkout, My account\.~', $i['settings-shop-parts']['detail'] ) );
	sells_site( $all, array( 'woocommerce_enable_myaccount_registration' => 'yes' ) );
	same( 'visitors can make an account there', 1, preg_match( '~: 4 .*can make an account~', implode( ' ', array_intersect_key( sells_night()['settings-shop-parts'], array( 'title' => 1, 'detail' => 1 ) ) ) ) );
	sells_site( array(), array( 'woocommerce_enable_myaccount_registration' => 'yes' ) );
	same( 'not without the page', false, isset( sells_night()['settings-shop-parts'] ) );
	$GLOBALS['template'] = 'Divi';
	foreach ( array(
		'Divi shows a cart'             => array( '<div id="top-header"><a href="/cart/" class="et-cart-info"><span>0 Items</span></a></div>', ': 1 The header still shows a cart. Divi does that as long as WooCommerce is on.' ),
		'Divi shows none'               => array( '<style>.et-cart-info{color:red}</style><div id="top-header"></div>', null ),
		'the home page does not answer' => array( 503, null ),
	) as $name => list( $home, $want ) ) {
		sells_site( array( 'html' => array( 0 => $home ) ) );
		$i = sells_night();
		same( "$name: looked at once", array( 'https://www.example.com/' ), $GLOBALS['asked'] );
		same( $name, $want, isset( $i['settings-shop-parts'] ) ? substr( $i['settings-shop-parts']['title'], -3 ) . ' ' . str_replace( ' GuardNgin changes nothing of this.', '', $i['settings-shop-parts']['detail'] ) : null );
	}
	sells_site( array( 'orders' => array( 31 => array( 'completed', time() - DAY_IN_SECONDS, 'checkout' ) ), 'pages' => array( 'checkout' => 12 ) ) );
	sells_night();
	same( 'a shop: nobody looks at the header', array(), $GLOBALS['asked'] );
	unset( $GLOBALS['template'] );
} );

group( 'sells: on the page', static function () {
	if ( ! function_exists( 'gn_board' ) ) {
		return; // Needs the part "look" before it.
	}
	sells_site( array( 'pay' => array( 'cod' => 'yes' ), 'pages' => array( 'checkout' => 12 ), 'products' => array( 7 => array( '1', 'instock' ) ), 'html' => array( 7 => sells_page( 7, false ) ) ) );
	// join 160: the list of an area has every point with its buttons too, so only the part above it is counted.
	$html = explode( '<h2>All areas</h2>', gn_board( ...array_values( sells_night() ) ) )[0];
	same( 'both answers are buttons, each once', array( 1, 1 ), array( substr_count( $html, 'data-fix="sells-yes"' ), substr_count( $html, 'data-fix="sells-no"' ) ) );
	same( 'their words', array( 1, 1 ), array( preg_match_all( '~<button[^>]*>Yes, people can buy<~', $html ), preg_match_all( '~<button[^>]*>No, it only shows products<~', $html ) ) );
	$bad = GuardNgin_Tools::item( 'settings-sells', 'ask', SELLS_ASK, 'GuardNgin could not look at: orders, <img src=x onerror=alert(1)>.' ) + array( 'who' => 'you' );
	same( 'what it could not look at stands there too, and never as HTML', array( 1, 0 ), array( substr_count( $page = explode( '<h2>All areas</h2>', gn_board( $bad ) )[0], 'GuardNgin could not look at: orders, &lt;img src=x' ), substr_count( $page, '<img src=x' ) ) );
	same( 'what was seen can be read at once, and only once', array( 0, 1 ), array( substr_count( $html, 'data-key="settings-sells-more"' ), substr_count( $html, 'GuardNgin saw: no order' ) ) );
	$things = GuardNgin_Board::things( GuardNgin_Runner::results() );
	same( 'one thing to do', array( array( 'settings-sells' ), array() ), array( array_column( $things['wait'], 'key' ), $things['now'] ) );
	GuardNgin_Fixes::apply( 'sells-no' );
	$html   = gn_board( ...array_values( sells_night() ) );
	$things = GuardNgin_Board::things( GuardNgin_Runner::results() );
	same( 'after No: nothing to do, one notice about the checkout', array( array(), array( 'settings-shop-parts' ) ), array( $things['wait'], array_column( $things['note'], 'key' ) ) );
	same( 'the way to change it is there', 1, substr_count( $html, 'data-fix="sells-yes"' ) );
	GuardNgin_Fixes::apply( 'sells-yes' );
	$html   = gn_board( ...array_values( sells_night() ) );
	$things = GuardNgin_Board::things( GuardNgin_Runner::results() );
	same( 'after Yes: nothing at all', array( array(), array(), array() ), array( $things['wait'], $things['now'], $things['note'] ) );
} );

group( 'sells: what the check of company details makes of it', static function () {
	if ( ! function_exists( 'law_look' ) ) {
		return; // Needs the part "law" before it.
	}
	$foot = law_foot( '<a href="/terms/">Terms</a>' );
	$at   = array( 'home' => 'https://www.example.com', 'law' => array( 'product' => 7 ) );
	$site = array( '/' => law_page( $foot ), '/privacy-policy/' => law_page( $foot, law_policy() ), '/?p=7' => law_page( $foot, '<p>Teh Boh RM12.00</p>' ) );
	$say  = static function ( $sells ) use ( $site, $at ) {
		sells_site( array(), array( 'guardngin_sells' => $sells ) );
		$i = law_look( $site, $at );
		return isset( $i['law-shop'] ) ? $i['law-shop']['status'] : '';
	};
	same( 'nobody knows, and there is no button: left out, and said', 'info', $say( array() ) );
	same( 'a catalog: not a word', '', $say( array( 'answer' => 'no', 'time' => time() ) ) );
	same( 'a shop for sure: looked at, also when no button was found', 'ask', $say( array( 'answer' => 'yes', 'time' => time() ) ) );
	same( 'the same when GuardNgin has seen it', 'ask', $say( array( 'seen' => 'shop', 'looked' => time() ) ) );
} );

group( 'sells: plugins that manage files in wp-admin', static function () {
	$why = GuardNgin_Check_Updates::not_needed();
	foreach ( array( 'wp-file-manager-pro', 'file-manager-advanced', 'file-manager-advanced-shortcode', 'filester', 'file-manager' ) as $folder ) {
		same( "$folder: the same reason as for the first one", $why['wp-file-manager'], isset( $why[ $folder ] ) ? $why[ $folder ] : '' );
	}
} );

group( 'sells: nothing is written where nothing may be written', static function () {
	$out = (string) shell_exec( 'GN_SELLS=readonly ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' sells 2>&1' );
	same( 'a check that may not write', '2 passed, 0 failed', trim( $out ) );
	$out = (string) shell_exec( 'GN_SELLS=off ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run.php' ) . ' sells 2>&1' );
	same( 'WooCommerce is on and did not start', '4 passed, 0 failed', trim( $out ) );
	same( 'the answer goes with the plugin', 1, preg_match_all( "~^\t+delete_option\( 'guardngin_sells' \);~m", file_get_contents( GUARDNGIN_DIR . 'uninstall.php' ) ) );
} );

unset( $GLOBALS['server'], $GLOBALS['woo'], $GLOBALS['links'], $GLOBALS['proofs_pages'] );
$GLOBALS['wpdb'] = new Fake_Db();
