<?php
/**
 * Can people buy on this website, or does it only show its products?
 *
 * Many websites use WooCommerce as a catalog. Rules that are right for a shop are wrong there, and the other way round a shop may never be
 * taken for a catalog. So there are three answers, and "unknown" counts as a shop everywhere.
 *
 * Who wants to know asks kind() or is_shop(). Both only read what is saved. GuardNgin looks by itself every night, and asks a person only
 * when it cannot tell. What a person says wins. After "No" a paid order makes it a shop again at once, and the question comes back.
 *
 * It only looks and asks: no page, no setting of WooCommerce and no order is changed. It wants to know whether there is an order, never
 * from whom.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';
require_once __DIR__ . '/class-guardngin-results.php';

/**
 * Class GuardNgin_Sells
 */
class GuardNgin_Sells {

	/** What is saved, see state(). */
	const OPTION = 'guardngin_sells';
	const PLUGIN = 'woocommerce/woocommerce.php';

	/** The question, or its answer. */
	const POINT = 'settings-sells';

	/** A shop without its checkout. */
	const CHECKOUT = 'settings-checkout';

	/** A catalog that still has parts of a shop. */
	const PARTS = 'settings-shop-parts';

	/** So many of the newest orders are looked at. Whether there is one is enough. */
	const FEW = 50;

	/** So many products are opened as a visitor. */
	const PAGES = 3;

	/** So many of the newest products are looked at for a price. Among all of them only one question is asked, see priced(). */
	const NEWEST = 100;

	/** So long GuardNgin tries by itself when something gave no answer. After that it asks. */
	const PATIENCE = 2 * DAY_IN_SECONDS;

	/** What was seen so long ago says nothing any more. */
	const OLD = 8 * DAY_IN_SECONDS;

	/**
	 * The signs before anybody has looked. Null = nobody knows.
	 *
	 * sold (a paid order of a customer in 12 months), came (one that is not paid: it waits, or has a status of another plugin), ever (an
	 * order at all), pay (number of payment methods that are on), price (a product that has one, -1 = it has a password, 0 = none),
	 * checkout (is its page public), all (number of products, no more than PAGES), soon ("coming soon" of WooCommerce is on), off
	 * (WooCommerce did not start), next (signs to look at), todo (products to open), buy (a button to buy was seen), open and shut (so many
	 * pages did open, and did not).
	 */
	const SIGNS = array(
		'sold'     => null,
		'came'     => null,
		'ever'     => null,
		'pay'      => null,
		'price'    => null,
		'checkout' => null,
		'all'      => null,
		'soon'     => false,
		'off'      => false,
		'next'     => array( 'sold', 'came', 'ever', 'pay', 'price', 'checkout', 'all' ),
		'todo'     => array(),
		'buy'      => false,
		'open'     => 0,
		'shut'     => 0,
	);

	/**
	 * What is this website? It only reads what is saved, so everybody can ask it at any time, also in a request of a visitor.
	 *
	 * @return string shop, catalog or unknown. Empty = WooCommerce is not on.
	 */
	public static function kind() {
		return self::is_on() ? self::of( self::state() ) : '';
	}

	/**
	 * Does it count as a shop? For everything where a mistake hurts a shop more than a catalog.
	 *
	 * @return bool
	 */
	public static function is_shop() {
		return in_array( self::kind(), array( 'shop', 'unknown' ), true );
	}

	/**
	 * Is WooCommerce on? Other plugins where people buy, book or pay are not looked at.
	 *
	 * @return bool
	 */
	public static function is_on() {
		return in_array( self::PLUGIN, (array) get_option( 'active_plugins', array() ), true ) || ( is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ self::PLUGIN ] ) );
	}

	/**
	 * What is saved.
	 *
	 * @param bool $fresh Not from the memory of this request: for who changes it.
	 * @return array answer (yes, no or empty), time (of the answer), order (the date of a paid order that came after "No"), said (the time of that
	 *               "No"), seen (what the last look says), looked (its time), blind (since when a look gets no answer).
	 */
	private static function state( $fresh = false ) {
		$s = $fresh ? GuardNgin_Lock::fresh( self::OPTION, array() ) : get_option( self::OPTION );
		return ( is_array( $s ) ? $s : array() ) + array( 'answer' => '', 'time' => 0, 'order' => 0, 'said' => 0, 'seen' => 'unknown', 'looked' => 0, 'blind' => 0 );
	}

	/**
	 * Save some of it.
	 *
	 * @param array $new See state().
	 * @return array All of it.
	 */
	private static function save( $new ) {
		$new += self::state( true );
		if ( ! GuardNgin_Site::readonly() ) {
			update_option( self::OPTION, $new, false );
		}
		return $new;
	}

	/**
	 * The kind that follows from what is saved.
	 *
	 * @param array $s See state().
	 * @return string shop, catalog or unknown.
	 */
	private static function of( $s ) {
		if ( $s['answer'] ) {
			return 'no' === $s['answer'] ? 'catalog' : 'shop';
		}
		if ( $s['order'] ) {
			return 'shop';
		}
		return $s['looked'] > time() - self::OLD && in_array( $s['seen'], array( 'shop', 'catalog' ), true ) ? $s['seen'] : 'unknown';
	}

	/**
	 * Step of the check, every night.
	 *
	 * @param GuardNgin_Job $job Its place.
	 * @return array|null Items. Null = it goes on in the next request.
	 */
	public static function sells( $job ) {
		if ( ! self::is_on() ) {
			return array();
		}
		$s = self::state( true );
		if ( 'no' === $s['answer'] ) {
			$id = self::ordered( $s['time'], 'paid' );
			if ( $id ) {
				$s = self::reopen( self::made( $id ) ); // The hook did not see it, for example an order that a program has put there.
			}
		}
		if ( ! $s['answer'] && ! $s['order'] ) {
			if ( ! isset( $job->data['next'] ) ) {
				$job->data = self::SIGNS;
			}
			while ( $job->data['next'] || $job->data['todo'] ) {
				if ( ! GuardNgin_Job::more() ) {
					return null; // One question at a time: a shop can have very many orders and products.
				}
				$job->data = $job->data['next'] ? self::look( $job->data ) : self::open( $job->data );
			}
			$kind  = self::judge( $job->data );
			$blind = 'unknown' === $kind && self::is_blind( $job->data );
			$s     = self::save( array( 'seen' => $kind, 'looked' => time(), 'blind' => $blind ? ( $s['blind'] ? $s['blind'] : time() ) : 0 ) );
		}
		if ( 'catalog' === self::of( $s ) && ! isset( $job->data['cart'] ) ) {
			if ( ! GuardNgin_Job::more() ) {
				return null;
			}
			$job->data['cart'] = self::has_cart();
		}
		return self::say( $s, $job->data );
	}

	/**
	 * Do something where no answer of the database, or of WooCommerce, must not look like "nothing". WooCommerce itself says nothing about it.
	 *
	 * @param callable $do Work.
	 * @return mixed Its result. Null = nobody knows.
	 */
	private static function ask( $do ) {
		return GuardNgin_Sight::aside(
			static function () use ( $do ) {
				global $wpdb;
				$errors = static function () {
					return isset( $GLOBALS['EZSQL_ERROR'] ) && is_array( $GLOBALS['EZSQL_ERROR'] ) ? count( $GLOBALS['EZSQL_ERROR'] ) : 0;
				};
				$before = $errors();
				try {
					$out = $do();
				} catch ( Throwable $e ) {
					return null;
				}
				return $errors() > $before || ( isset( $wpdb->ready ) && ! $wpdb->ready ) ? null : $out;
			}
		);
	}

	/**
	 * The newest order of a customer since then. One that somebody has written by hand in wp-admin is no sign that visitors can buy.
	 *
	 * @param int    $since Time.
	 * @param string $which paid, sold (also when the money went back) or came (not paid: it waits, or has a status of another plugin. Not
	 *                      one that failed or was cancelled, and no cart that is only at the checkout).
	 * @return int|null Id, 0 = none. Null = nobody knows.
	 */
	private static function ordered( $since, $which ) {
		if ( ! function_exists( 'wc_get_orders' ) || ! function_exists( 'wc_get_is_paid_statuses' ) || ! function_exists( 'wc_get_order_statuses' ) ) {
			return null;
		}
		return self::ask(
			static function () use ( $since, $which ) {
				$status = wc_get_is_paid_statuses();
				if ( 'paid' !== $which ) {
					$status[] = 'refunded';
				}
				if ( 'came' === $which ) {
					$status = array_diff( preg_replace( '~^wc-~', '', array_keys( wc_get_order_statuses() ) ), $status, array( 'failed', 'cancelled', 'checkout-draft' ) );
				}
				if ( ! $status ) {
					return 0; // WooCommerce would take that as "all".
				}
				$look = array(
					'type'         => 'shop_order',
					'status'       => array_values( array_unique( $status ) ),
					'date_created' => '>' . (int) $since,
					'limit'        => self::FEW,
					'return'       => 'ids',
				);
				$all  = wc_get_orders( $look );
				return $all ? (int) current( array_diff( $all, wc_get_orders( array( 'post__in' => $all, 'created_via' => 'admin' ) + $look ) ) ) : 0;
			}
		);
	}

	/**
	 * The date of an order.
	 *
	 * @param int|WC_Order $order Id, or the order.
	 * @return int Time. Nobody knows it = now.
	 */
	private static function made( $order ) {
		$at = self::ask(
			static function () use ( $order ) {
				$order = is_object( $order ) ? $order : wc_get_order( $order );
				$at    = $order ? $order->get_date_created() : null;
				return $at ? $at->getTimestamp() : 0;
			}
		);
		return $at ? $at : time();
	}

	/**
	 * Look at the next sign from inside. What a clear answer does not need is not looked at.
	 *
	 * @param array $d See SIGNS.
	 * @return array The same with what was seen.
	 */
	private static function look( $d ) {
		$sign = array_shift( $d['next'] );
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array( 'off' => true, 'next' => array() ) + $d;
		}
		if ( 'sold' === $sign || 'came' === $sign ) {
			$id         = self::ordered( time() - 365 * DAY_IN_SECONDS, $sign );
			$d[ $sign ] = null === $id ? null : $id > 0;
			$d['next']  = $d['sold'] ? array() : $d['next'];
			return $d;
		}
		$d[ $sign ] = self::ask(
			static function () use ( $sign, $d ) {
				switch ( $sign ) {
					case 'ever':
						return array() !== wc_get_orders( array( 'type' => 'shop_order', 'limit' => 1, 'return' => 'ids' ) );
					case 'pay':
						$n = 0;
						foreach ( WC()->payment_gateways()->payment_gateways() as $way ) {
							$n += isset( $way->enabled ) && 'yes' === $way->enabled ? 1 : 0;
						}
						return $n;
					case 'price':
						return self::priced();
					case 'checkout':
						return self::page( 'checkout' ) > 0;
				}
				return self::products( self::PAGES, (int) $d['price'] );
			}
		);
		if ( 'all' === $sign ) {
			$products  = (array) $d['all'];
			$d['all']  = null === $d['all'] ? null : count( $products );
			$d['soon'] = 'yes' === get_option( 'woocommerce_coming_soon' );
			// Only when a button, or none, can decide it.
			if ( 'unknown' === self::judge( $d ) && ! self::is_blind( $d ) && ! $d['soon'] && ( ( $d['pay'] && $d['checkout'] ) || ! $d['ever'] ) ) {
				$d['todo'] = $products;
			}
		}
		return $d;
	}

	/**
	 * Is there a product with a price? This is the only question about all products. Nothing is sorted, so it is a quick one: 0.05 s when none of
	 * 50,000 has a price.
	 *
	 * @return int Id. 0 = none, -1 = one that visitors see only with a password.
	 */
	private static function priced() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT IF( p.post_password = '', p.ID, -1 ) FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = '_price' AND m.meta_value <> '' WHERE p.post_type = 'product' AND p.post_status = 'publish' LIMIT 1" );
	}

	/**
	 * The newest products that visitors can see. First those with a price that are not sold out: these have a button, if there is one.
	 *
	 * Both questions stay as small with 50,000 products: an index has the newest ones, and only their own fields are read. To search all
	 * products for the best ones read 2.5 million lines when all were sold out, or cost nothing, or had no price.
	 *
	 * @param int      $max    This many.
	 * @param int|null $priced What priced() says. Null = ask it, when none of the newest has a price.
	 * @return array Ids.
	 */
	public static function products( $max, $priced = null ) {
		global $wpdb;
		$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_type = 'product' AND post_status = 'publish' AND post_password = '' ORDER BY post_date DESC, ID DESC LIMIT " . self::NEWEST ) );
		if ( ! $ids ) {
			return array();
		}
		list( $buy, $price ) = self::fields( $ids );
		if ( ! $price ) {
			$priced = null === $priced ? self::priced() : $priced;
			if ( $priced > 0 && ! in_array( $priced, $ids, true ) ) {
				$ids[]               = $priced;
				list( $buy, $price ) = self::fields( array( $priced ) );
			}
		}
		return array_slice( array_values( array_unique( array_merge( array_intersect( $ids, $buy ), array_intersect( $ids, $price ), $ids ) ) ), 0, $max );
	}

	/**
	 * Which of these products cost something?
	 *
	 * @param array $ids Products.
	 * @return array Ids of those that are not sold out, ids of all that cost something.
	 */
	private static function fields( $ids ) {
		global $wpdb;
		$price = array();
		$gone  = array();
		foreach ( (array) $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM $wpdb->postmeta WHERE post_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ") AND meta_key IN ('_price', '_stock_status')" ) as $row ) {
			if ( '_price' === $row->meta_key && (float) $row->meta_value > 0 ) {
				$price[] = (int) $row->post_id;
			} elseif ( '_stock_status' === $row->meta_key && 'outofstock' === $row->meta_value ) {
				$gone[] = (int) $row->post_id;
			}
		}
		return array( array_diff( $price, $gone ), $price );
	}

	/**
	 * A page of WooCommerce, when visitors can open it.
	 *
	 * @param string $name cart, checkout or myaccount.
	 * @return int Id, 0 = none.
	 */
	private static function page( $name ) {
		$id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( $name ) : (int) get_option( 'woocommerce_' . $name . '_page_id' );
		return $id > 0 && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/**
	 * Open the next product as a visitor, and look for a button to buy it.
	 *
	 * @param array $d See SIGNS.
	 * @return array The same with what was seen.
	 */
	private static function open( $d ) {
		require_once __DIR__ . '/class-guardngin-law-page.php';
		$id = array_shift( $d['todo'] );
		$r  = GuardNgin_Sight::aside(
			static function () use ( $id ) {
				return GuardNgin_Tools::get( (string) get_permalink( $id ) );
			}
		);
		// A login, "coming soon" or the home page in its place is not the product.
		if ( 200 !== $r['code'] || ! preg_match( '~\bpostid-' . (int) $id . '\b|\bid\s*=\s*["\']?\s*product-' . (int) $id . '(?![\w-])~', $r['body'] ) ) {
			++$d['shut'];
			return $d;
		}
		++$d['open'];
		if ( GuardNgin_Law_Page::buys( $r['body'] ) ) {
			$d['buy']  = true;
			$d['todo'] = array();
		}
		return $d;
	}

	/**
	 * Does the header still show a cart? Divi puts one there as soon as WooCommerce is on.
	 *
	 * @return bool|null Null = nobody looked.
	 */
	private static function has_cart() {
		if ( ! GuardNgin_Tools::divi() ) {
			return null;
		}
		$r = GuardNgin_Sight::aside(
			static function () {
				return GuardNgin_Tools::get( home_url( '/' ) );
			}
		);
		return 200 === $r['code'] ? 1 === preg_match( '~\bclass\s*=\s*(?:["\'][^"\'>]*)?\bet-cart-info\b~i', $r['body'] ) : null;
	}

	/**
	 * What do the signs say?
	 *
	 * @param array $d See SIGNS.
	 * @return string shop, catalog or unknown.
	 */
	public static function judge( $d ) {
		if ( $d['sold'] || ( $d['pay'] && $d['checkout'] && $d['buy'] ) ) {
			return 'shop';
		}
		foreach ( array( 'sold', 'came', 'ever', 'pay', 'price', 'all' ) as $sign ) {
			if ( null === $d[ $sign ] ) {
				return 'unknown';
			}
		}
		if ( $d['came'] ) {
			return 'unknown'; // Customers do order here, for example with a plugin for quotes. So it is never called a catalog without asking.
		}
		if ( ! $d['all'] ) {
			return 'unknown'; // Without a product nobody can say what it will be.
		}
		if ( ! $d['pay'] && ! $d['price'] ) {
			return 'catalog';
		}
		$none = $d['open'] && ! $d['todo'] && ! $d['shut'] && ! $d['buy'];
		return ! $d['ever'] && ( ! $d['pay'] || ! $d['price'] ) && $none ? 'catalog' : 'unknown';
	}

	/**
	 * Was there something that gave no answer?
	 *
	 * @param array $d See SIGNS.
	 * @return bool
	 */
	private static function is_blind( $d ) {
		return $d['shut'] > 0 || in_array( null, array( $d['sold'], $d['came'], $d['ever'], $d['pay'], $d['price'], $d['all'], $d['checkout'] ), true );
	}

	/**
	 * What GuardNgin saw, and where it got no answer. The page shows it under the question.
	 *
	 * @param array $d See SIGNS, or nothing.
	 * @return string With a space before it.
	 */
	private static function saw( $d ) {
		if ( ! array_key_exists( 'sold', $d ) ) {
			return '';
		}
		if ( $d['sold'] ) {
			return ' GuardNgin saw: a paid order in the last 12 months.';
		}
		$n   = array( 1 => 'one', 2 => 'two', 3 => 'three' );
		$out = array();
		if ( isset( $d['sold'], $d['came'], $d['ever'] ) ) {
			$out[] = $d['came'] ? 'an order of a customer in the last 12 months, but no paid one' : ( $d['ever'] ? 'orders, but no paid one of a customer in the last 12 months' : 'no order' );
		}
		if ( null !== $d['pay'] ) {
			$out[] = $d['pay'] ? ( 1 === $d['pay'] ? 'a payment method that is on' : $d['pay'] . ' payment methods that are on' ) : 'no payment method that is on';
		}
		if ( null !== $d['price'] ) {
			$out[] = $d['price'] ? 'products with a price' : 'no product with a price';
		}
		if ( $d['pay'] && false === $d['checkout'] ) {
			$out[] = 'no public checkout';
		}
		if ( $d['open'] ) {
			$out[] = $d['buy'] ? 'a button to buy' : 'no button to buy on ' . $n[ $d['open'] ] . ( 1 === $d['open'] ? ' product' : ' products' );
		}
		if ( $d['shut'] ) {
			$out[] = $n[ $d['shut'] ] . ( 1 === $d['shut'] ? ' product that did not open' : ' products that did not open' );
		}
		$dark = array_keys(
			array_filter(
				array(
					'orders'          => ! isset( $d['sold'], $d['came'], $d['ever'] ),
					'payment methods'   => ! isset( $d['pay'] ),
					'products'        => ! isset( $d['price'], $d['all'] ),
					'checkout page'   => ! isset( $d['checkout'] ),
				)
			)
		);
		return ( $out ? ' GuardNgin saw: ' . implode( ', ', $out ) . '.' : '' ) . ( $dark ? ' GuardNgin could not look at: ' . implode( ', ', $dark ) . '.' : '' );
	}

	/**
	 * The points.
	 *
	 * @param array $s See state().
	 * @param array $d See SIGNS, and cart (see has_cart()). Nothing = a person has answered, and nobody looked.
	 * @return array Items.
	 */
	private static function say( $s, $d ) {
		$t    = 'GuardNgin_Tools';
		$kind = self::of( $s );
		$no   = 'This website only shows products';
		$left = ' So GuardNgin leaves out what is only for shops. Is that wrong? Press the button.';
		if ( $s['order'] ) {
			return array_merge( array( self::question( $s ) ), self::checkout() );
		}
		if ( 'shop' === $kind ) {
			// No notice: that is the usual case. The button is for a shop that is none any more.
			return array_merge( array( $t::item( self::POINT, 'ok', 'People can buy on this website', $s['answer'] ? 'Somebody said so on ' . wp_date( 'j M Y', $s['time'] ) . '.' : ltrim( self::saw( $d ) ), 'sells-no' ) ), self::checkout() );
		}
		if ( 'catalog' === $kind ) {
			$why = $s['answer'] ? 'Somebody said on ' . wp_date( 'j M Y', $s['time'] ) . ' that nobody can buy here.' . $left . ' GuardNgin asks again as soon as somebody pays for an order.' : 'Nobody can buy here.' . $left . self::saw( $d );
			return array_merge( array( $t::item( self::POINT, 'info', $no, $why, 'sells-yes' ) ), self::parts( isset( $d['cart'] ) && $d['cart'] ) );
		}
		if ( $d['off'] ) {
			return array( $t::item( self::POINT, 'info', 'Can people buy on this website? GuardNgin could not look', 'WooCommerce is on in the list of plugins, but it did not start. GuardNgin tries again every night. Until then the website counts as a shop.' ) + array( 'unknown' => 'try' ) );
		}
		if ( 0 === $d['all'] && ! $d['came'] ) {
			return array( $t::item( self::POINT, 'info', 'WooCommerce is on, but this website has no products yet', 'So nobody can say if it is a shop. Until then it counts as one.' ) );
		}
		if ( $s['blind'] && $s['blind'] > time() - self::PATIENCE ) {
			return array( $t::item( self::POINT, 'info', 'Can people buy on this website? GuardNgin could not look', 'Something gave no answer. GuardNgin tries again by itself. Until then the website counts as a shop.' . self::saw( $d ) ) + array( 'unknown' => 'try' ) );
		}
		if ( $d['soon'] ) {
			return array( $t::item( self::POINT, 'info', 'The shop is not open yet', 'Visitors see "coming soon" of WooCommerce in its place. Until it opens the website counts as a shop.' ) );
		}
		return array( self::question( $s, $d ) );
	}

	/**
	 * The question.
	 *
	 * @param array $s See state().
	 * @param array $d See SIGNS, or nothing.
	 * @return array Item.
	 */
	private static function question( $s, $d = array() ) {
		$why = $s['order']
			? 'Somebody said' . ( $s['said'] ? ' on ' . wp_date( 'j M Y', $s['said'] ) : '' ) . ' that nobody can buy here. After that a customer paid for an order, so the website counts as a shop again. Until somebody answers, this stays so. GuardNgin saw: a paid order on ' . wp_date( 'j M Y', $s['order'] ) . '.'
			: 'WooCommerce is on, and GuardNgin cannot tell by itself. A shop needs other rules than a website that only shows its products. Until somebody answers, it counts as a shop.' . self::saw( $d );
		return GuardNgin_Tools::item( self::POINT, 'ask', 'Can people buy on this website?', $why, 'sells-yes' ) + array( 'fixes' => array( 'sells-no' ), 'who' => 'you' );
	}

	/**
	 * A shop without a checkout loses every order. In a catalog the same is right, so only a shop that is one for sure gets this point.
	 *
	 * @return array Items.
	 */
	private static function checkout() {
		$is = self::ask(
			static function () {
				return self::page( 'checkout' ) > 0;
			}
		);
		return false === $is ? array( GuardNgin_Tools::item( self::CHECKOUT, 'ask', 'The checkout page of the shop is missing', 'WooCommerce has no published page for the checkout, so nobody can pay. Is there one under Pages that is a draft, or private? Publish it. Is there another one? Choose it in WooCommerce > Settings > Advanced. Is there none? WooCommerce > Status > Tools > "Create default WooCommerce pages" makes the missing ones, and the others stay.' ) + GuardNgin_Edit_Links::at( 'admin.php?page=wc-settings&tab=advanced', 'Choose the checkout page' ) + array( 'who' => 'you' ) ) : array();
	}

	/**
	 * What is left of a shop in a catalog. GuardNgin changes none of it: a person decides.
	 *
	 * @param bool $cart Does the header show a cart?
	 * @return array Items.
	 */
	private static function parts( $cart ) {
		$open = self::ask(
			static function () {
				return array_keys( array_filter( array( 'Cart' => self::page( 'cart' ), 'Checkout' => self::page( 'checkout' ), 'My account' => self::page( 'myaccount' ) ) ) );
			}
		);
		$say  = $open ? array( 'Pages that visitors can still open: ' . implode( ', ', $open ) . '. Nobody needs them? Set them to "Draft".' ) : array();
		$n    = count( (array) $open );
		if ( $open && in_array( 'My account', $open, true ) && 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) ) {
			++$n;
			$say[] = 'On the page "My account" visitors can make an account: WooCommerce > Settings > Accounts.';
		}
		if ( $cart ) {
			++$n;
			$say[] = 'The header still shows a cart. Divi does that as long as WooCommerce is on.';
		}
		return $n ? array( GuardNgin_Tools::item( self::PARTS, 'ask', 'Parts of a shop that are still there, although nobody can buy: ' . $n, implode( ' ', $say ) . ' GuardNgin changes nothing of this.' ) + array( 'who' => 'team' ) ) : array();
	}

	/**
	 * A customer paid for an order. When somebody has said that nobody can buy here, it is a shop again from this moment.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function paid( $order ) {
		$s = self::state( true );
		if ( 'no' !== $s['answer'] || ! is_a( $order, 'WC_Order' ) || 'shop_order' !== $order->get_type() || 'admin' === $order->get_created_via() ) {
			return;
		}
		$made = $order->get_date_created();
		if ( $made && $made->getTimestamp() > $s['time'] ) { // An old order that is only finished now says nothing new.
			$s = self::reopen( $made->getTimestamp() );
			GuardNgin_Results::replace( 'settings', self::question( $s ) + array( 'step' => 'sells' ), true );
		}
	}

	/**
	 * The answer "No" does not hold any more.
	 *
	 * @param int $order Date of the order.
	 * @return array See state().
	 */
	private static function reopen( $order ) {
		$s = self::state( true );
		$s = self::save( array( 'answer' => '', 'time' => 0, 'order' => $order, 'said' => $s['time'] ) );
		if ( ! GuardNgin_Site::readonly() ) {
			GuardNgin_Law::save( array( 'week' => array() ) );
			GuardNgin_Events::add( 'guard', self::POINT, 'info', 'A customer paid for an order, so this website counts as a shop again' );
		}
		return $s;
	}

	/**
	 * A person answers the question. Called by the fixes "sells-yes" and "sells-no", so that it stands in History with its Undo.
	 *
	 * @param string $to yes or no.
	 * @return array ok, message, old and new for Undo.
	 */
	public static function answer( $to ) {
		if ( ! self::is_on() ) {
			return array( 'ok' => false, 'message' => 'WooCommerce is not on, so nobody can buy here anyway.' );
		}
		$old = array_intersect_key( self::state( true ), array( 'answer' => 1, 'time' => 1, 'order' => 1, 'said' => 1 ) );
		if ( $to === $old['answer'] ) {
			return array( 'ok' => false, 'message' => 'That is the answer already.' );
		}
		$new = array( 'answer' => $to, 'time' => time(), 'order' => 0, 'said' => 0 );
		if ( ! self::set( $new ) ) {
			return array( 'ok' => false, 'message' => 'The database did not keep the answer.' );
		}
		return array( 'ok' => true, 'message' => 'yes' === $to ? 'Saved: people can buy here.' : 'Saved: this website only shows products. GuardNgin asks again when somebody pays for an order.', 'old' => $old, 'new' => $new );
	}

	/**
	 * Undo of an answer.
	 *
	 * @param array $line Line of the log.
	 * @return array ok, message.
	 */
	public static function undo( $line ) {
		if ( array_intersect_key( self::state( true ), $line['new'] ) != $line['new'] ) { // phpcs:ignore WordPress.PHP.StrictComparisons -- the order of the fields does not count.
			return array( 'ok' => false, 'message' => 'The answer has changed since then. Nothing was put back.' );
		}
		if ( ! self::set( $line['old'] ) ) {
			return array( 'ok' => false, 'message' => 'The database did not keep the change.' );
		}
		return array( 'ok' => true, 'message' => $line['old']['answer'] ? 'The answer before it is back.' : 'The answer is gone. GuardNgin looks by itself again.' );
	}

	/**
	 * Save an answer, and read it once more. The check of company details looks at a shop in another way, so it begins again.
	 *
	 * @param array $new answer, time, order and said.
	 * @return bool Is it saved?
	 */
	private static function set( $new ) {
		self::save( $new );
		GuardNgin_Law::save( array( 'week' => array() ) );
		return array_intersect_key( self::state( true ), $new ) == $new; // phpcs:ignore WordPress.PHP.StrictComparisons -- as in undo().
	}
}
